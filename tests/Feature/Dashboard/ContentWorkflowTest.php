<?php

use App\Enums\ContentStage;
use App\Enums\ContentType;
use App\Enums\DashboardRole;
use App\Filament\Dashboard\Resources\ContentItems\Pages\CreateContentItem;
use App\Filament\Dashboard\Resources\ContentItems\Pages\EditContentItem;
use App\Models\ContentItem;
use App\Notifications\Dashboard\ContentItemNotification;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;
use Database\Seeders\DashboardSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, DashboardSeeder::class]);
    Notification::fake();

    $this->head = dashboardUser(DashboardRole::DigitalHead);
    $this->creator = dashboardUser(DashboardRole::Creator);
    $this->actingAs($this->head);
    Filament::setCurrentPanel('dashboard');
});

/** An item waiting in Approval, made by the head for the creator. */
function itemInApproval(array $attributes = []): ContentItem
{
    $item = ContentItem::factory()->create([
        'pic_id' => test()->creator->id,
        'approver_id' => test()->head->id,
        'drive_url' => 'https://drive.google.com/file/d/abc',
        ...$attributes,
    ]);
    toApproval($item);

    return $item;
}

it('logs the first stage and every move, with who and why', function () {
    $item = ContentItem::factory()->create(['pic_id' => $this->creator->id]);
    $item->moveTo(ContentStage::Production, 'Mulai syuting');

    $logs = $item->stageLogs()->reorder('id')->get();

    expect($logs)->toHaveCount(2)
        ->and($logs[0]->from_stage)->toBeNull()
        ->and($logs[0]->to_stage)->toBe(ContentStage::Planning)
        ->and($logs[1]->from_stage)->toBe(ContentStage::Planning)
        ->and($logs[1]->to_stage)->toBe(ContentStage::Production)
        ->and($logs[1]->user_id)->toBe($this->head->id)
        ->and($logs[1]->note)->toBe('Mulai syuting');
});

it('does not log an edit that keeps the stage', function () {
    $item = ContentItem::factory()->create();
    $item->update(['title' => 'Judul baru']);

    expect($item->stageLogs()->count())->toBe(1);
});

it('never publishes without an approval', function (ContentStage $stage) {
    $item = ContentItem::factory()->create(['drive_url' => 'https://drive.google.com/x']);

    expect(fn () => $item->moveTo($stage))->toThrow(ValidationException::class)
        ->and($item->fresh()->stage)->toBe(ContentStage::Planning);
})->with([ContentStage::Publishing, ContentStage::Evaluation]);

it('needs the Drive link before Quality Control', function () {
    $item = ContentItem::factory()->create();

    expect(fn () => $item->moveTo(ContentStage::Qc))->toThrow(ValidationException::class, 'Isi link Google Drive dulu sebelum masuk Quality Control.');
});

it('records the post link and publish time before monitoring starts', function () {
    $item = itemInApproval();
    $item->refresh()->approve($this->head);

    expect(fn () => $item->refresh()->moveTo(ContentStage::Evaluation))
        ->toThrow(ValidationException::class, 'Isi link postingan dan jadwal tayang dulu sebelum masuk Monitoring & Evaluasi.');

    $item->refresh()->update(['published_url' => 'https://www.instagram.com/p/abc', 'publish_at' => now()]);
    expect(fn () => $item->refresh()->moveTo(ContentStage::Evaluation))
        ->toThrow(ValidationException::class, 'Lakukan Cek sebelum publikasi dulu (SOP Bab 6-1).');

    $item->refresh()->confirmPublishCheck($this->head);
    $item->refresh()->moveTo(ContentStage::Evaluation);

    expect($item->fresh()->stage)->toBe(ContentStage::Evaluation);
});

it('has the PIC tick every point of the pre-publishing check, which a change of content undoes', function () {
    $item = itemInApproval();
    $item->refresh()->approve($this->head);
    $this->actingAs($this->creator); // the PIC

    Livewire::test(EditContentItem::class, ['record' => $item->getKey()])
        ->callAction('publishCheck', ['checks' => ['caption', 'spelling']])
        ->assertHasActionErrors(['checks']);
    expect($item->fresh()->publish_checked_at)->toBeNull();

    Livewire::test(EditContentItem::class, ['record' => $item->getKey()])
        ->callAction('publishCheck', ['checks' => array_keys(ContentItem::PUBLISH_CHECKLIST)])
        ->assertHasNoActionErrors();
    expect($item->fresh())->publish_checked_by->toBe($this->creator->id)->publish_checked_at->not->toBeNull();

    // A substantial edit sends it back to Approval: the check goes with the approval.
    $this->actingAs($this->head);
    $item->refresh()->update(['caption' => 'Caption baru']);
    expect($item->fresh())->stage->toBe(ContentStage::Approval)->publish_checked_at->toBeNull();
});

it('adds the paid partnership label to the check for commercial content only', function () {
    expect((new ContentItem(['content_type' => ContentType::Komersial]))->publishChecklist())->toHaveKey('paid_label')
        ->and((new ContentItem(['content_type' => ContentType::Rutin]))->publishChecklist())->not->toHaveKey('paid_label');
});

it('keeps commercial content at Content Brief until Marketing & Sales\' brief is complete', function () {
    $item = ContentItem::factory()->create(['content_type' => ContentType::Komersial, 'commercial_brief' => ['client' => 'Brand X']]);
    $item->moveTo(ContentStage::Brief);

    expect(fn () => $item->refresh()->moveTo(ContentStage::Production))
        ->toThrow(ValidationException::class, 'Konten komersial butuh brief resmi Marketing & Sales. Lengkapi dulu: Tujuan kampanye, Materi dan pesan utama, Deliverable yang dijanjikan, Jadwal publikasi, Ketentuan khusus dari klien, PIC Marketing & Sales.');

    $item->refresh()->update(['commercial_brief' => completeCommercialBrief()]);
    $item->refresh()->moveTo(ContentStage::Production);
    expect($item->fresh()->stage)->toBe(ContentStage::Production);

    // Other content types need no such brief.
    $rutin = ContentItem::factory()->create();
    $rutin->moveTo(ContentStage::Production);
    expect($rutin->fresh()->stage)->toBe(ContentStage::Production);
});

it('shows the commercial brief fields only for commercial content', function () {
    Livewire::test(CreateContentItem::class)
        ->fillForm(['content_type' => ContentType::Rutin->value])
        ->assertFormFieldHidden('commercial_brief.client')
        ->fillForm(['content_type' => ContentType::Komersial->value])
        ->assertFormFieldVisible('commercial_brief.client');
});

it('reaches Approval only through Quality Control', function (ContentStage $from) {
    $item = ContentItem::factory()->create(['drive_url' => 'https://drive.google.com/x']);
    $item->moveTo($from);

    expect(fn () => $item->moveTo(ContentStage::Approval))
        ->toThrow(ValidationException::class, 'Konten harus lolos Quality Control dulu sebelum masuk Approval.')
        ->and($item->fresh()->stage)->toBe($from);
})->with([ContentStage::Planning, ContentStage::Production, ContentStage::Editing]);

it('lets the content strategist pass QC or send it back with a note, and tells the right people', function () {
    $strategist = dashboardUser(DashboardRole::ContentStrategist);
    $item = ContentItem::factory()->create([
        'pic_id' => $this->creator->id, 'approver_id' => $this->head->id, 'drive_url' => 'https://drive.google.com/x',
    ]);
    Notification::fake();

    $this->actingAs($this->creator);
    $item->moveTo(ContentStage::Qc);
    Notification::assertSentTo($strategist, ContentItemNotification::class, fn ($n) => $n->kind === ContentItemNotification::QC);
    Notification::assertNotSentTo($this->head, ContentItemNotification::class); // RACI: the Head is only informed of QC

    // The creator can't pass their own QC.
    expect(fn () => $item->passQc($this->creator))->toThrow(AuthorizationException::class);

    $item->refresh()->requestQcFix($strategist, 'Subtitle typo di detik 12');
    expect($item->fresh())->stage->toBe(ContentStage::Editing)
        ->and($item->stageLogs()->first()->note)->toBe('Perbaikan QC: Subtitle typo di detik 12');
    Notification::assertSentTo($this->creator, ContentItemNotification::class,
        fn ($n) => $n->kind === ContentItemNotification::QC_FIX && $n->note === 'Subtitle typo di detik 12');

    $item->refresh()->moveTo(ContentStage::Qc);
    $item->refresh()->passQc($strategist);
    expect($item->fresh())->stage->toBe(ContentStage::Approval)->approval_requested_at->not->toBeNull()
        ->and($item->stageLogs()->first()->note)->toBe('Lolos QC');
    Notification::assertSentTo($this->head, ContentItemNotification::class, fn ($n) => $n->kind === ContentItemNotification::APPROVAL);
});

it('tells the head about QC when the department has no content strategist', function () {
    $item = ContentItem::factory()->create(['pic_id' => $this->creator->id, 'drive_url' => 'https://drive.google.com/x']);
    Notification::fake();
    $this->actingAs($this->creator);

    $item->moveTo(ContentStage::Qc);

    Notification::assertSentTo($this->head, ContentItemNotification::class, fn ($n) => $n->kind === ContentItemNotification::QC);
});

it('moves an approved item to Publishing and records who approved', function () {
    $item = itemInApproval();
    $item->approve($this->head);

    expect($item->fresh())
        ->stage->toBe(ContentStage::Publishing)
        ->approved_by->toBe($this->head->id)
        ->approved_at->not->toBeNull()
        ->and($item->stageLogs()->first()->note)->toBe('Disetujui');
});

it('only lets the right roles approve each content type', function (DashboardRole $role, ContentType $type, bool $allowed) {
    $brief = $type === ContentType::Komersial ? ['commercial_brief' => completeCommercialBrief()] : [];
    $item = itemInApproval(['content_type' => $type, ...$brief]);
    $attempt = fn () => $item->approve(dashboardUser($role));

    $allowed ? $attempt() : expect($attempt)->toThrow(AuthorizationException::class);
    expect($item->fresh()->stage)->toBe($allowed ? ContentStage::Publishing : ContentStage::Approval);
})->with([
    'head, rutin' => [DashboardRole::DigitalHead, ContentType::Rutin, true],
    'head, komersial' => [DashboardRole::DigitalHead, ContentType::Komersial, true],
    'head, sensitif (escalated)' => [DashboardRole::DigitalHead, ContentType::Sensitif, false],
    'management, sensitif' => [DashboardRole::Management, ContentType::Sensitif, true],
    'strategist, rutin' => [DashboardRole::ContentStrategist, ContentType::Rutin, false],
    'creator, rutin' => [DashboardRole::Creator, ContentType::Rutin, false],
]);

it('lets the head delegate an approval right to one person', function () {
    $strategist = dashboardUser(DashboardRole::ContentStrategist);
    $strategist->givePermissionTo(ContentType::Rutin->permission());

    $item = itemInApproval();
    $item->approve($strategist);

    expect($item->fresh()->stage)->toBe(ContentStage::Publishing);
});

it('cannot approve an item that is not waiting for approval', function () {
    $item = ContentItem::factory()->create();

    expect(fn () => $item->approve($this->head))->toThrow(AuthorizationException::class);
});

it('sends a substantially edited approved item back to Approval', function (string $field, mixed $value) {
    $item = itemInApproval();
    $item->approve($this->head);

    $item->update([$field => $value]);

    expect($item->fresh())
        ->stage->toBe(ContentStage::Approval)
        ->approved_at->toBeNull()
        ->approved_by->toBeNull()
        ->and($item->stageLogs()->first()->note)->toContain('persetujuan ulang');
    Notification::assertSentTo($this->head, ContentItemNotification::class, fn ($n) => $n->kind === ContentItemNotification::APPROVAL);
})->with([
    'caption' => ['caption', 'Caption baru'],
    'title' => ['title', 'Judul lain'],
    'drive link' => ['drive_url', 'https://drive.google.com/file/d/v2'],
    'platforms' => ['platforms', ['tiktok']],
]);

it('keeps the approval after a minor edit', function () {
    $item = itemInApproval();
    $item->approve($this->head);

    $item->update(['publish_at' => now()->addDay(), 'published_url' => 'https://instagram.com/p/x']);

    expect($item->fresh()->stage)->toBe(ContentStage::Publishing);
});

it('drops the approval when an item is moved back, so it cannot skip re-approval', function () {
    $item = itemInApproval();
    $item->approve($this->head);

    $item->moveTo(ContentStage::Editing);

    expect($item->fresh()->approved_at)->toBeNull()
        ->and(fn () => $item->moveTo(ContentStage::Publishing))->toThrow(ValidationException::class);
});

it('sends a revision back to Editing and tells the PIC why', function () {
    $item = itemInApproval();
    $item->requestRevision($this->head, 'Logo terlalu kecil');

    expect($item->fresh()->stage)->toBe(ContentStage::Editing)
        ->and($item->stageLogs()->first()->note)->toBe('Minta revisi: Logo terlalu kecil');
    Notification::assertSentTo($this->creator, ContentItemNotification::class,
        fn ($n) => $n->kind === ContentItemNotification::REVISION && $n->note === 'Logo terlalu kecil');
});

it('tells the PIC when they are assigned, but not when they assign themselves', function () {
    ContentItem::factory()->create(['pic_id' => $this->creator->id]);
    ContentItem::factory()->create(['pic_id' => $this->head->id]);

    Notification::assertSentTo($this->creator, ContentItemNotification::class, fn ($n) => $n->kind === ContentItemNotification::ASSIGNED);
    Notification::assertNotSentTo($this->head, ContentItemNotification::class);
});

it('renders the workflow email in Indonesian with a dashboard link', function () {
    $item = itemInApproval();
    $notification = new ContentItemNotification($item, ContentItemNotification::REVISION, 'Perbaiki audio');
    $mail = $notification->toMail($this->creator);

    expect($notification->locale)->toBe('id')
        ->and($mail->subject)->toBe("Revisi diminta: {$item->title}")
        ->and($mail->actionUrl)->toContain("/dashboard/content-items/{$item->id}/edit")
        ->and(implode(' ', $mail->introLines))->toContain('Perbaiki audio');
});

it('counts the approval SLA in working hours', function (string $from, int $minutes, string $due) {
    expect(WorkingHours::addMinutes(CarbonImmutable::parse($from, 'Asia/Jakarta'), $minutes)->format('D Y-m-d H:i'))->toBe($due);
})->with([
    'within the day' => ['2026-12-14 10:00', 240, 'Mon 2026-12-14 14:00'],
    'before office hours' => ['2026-12-14 07:00', 240, 'Mon 2026-12-14 13:00'],
    'over the weekend' => ['2026-12-18 15:00', 240, 'Mon 2026-12-21 11:00'],
    'one working day' => ['2026-12-14 10:00', 480, 'Tue 2026-12-15 10:00'],
    'asked on Saturday' => ['2026-12-19 10:00', 60, 'Mon 2026-12-21 10:00'],
]);

it('flags an approval past its SLA, but never for types decided by urgency', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Jakarta'));
    $rutin = itemInApproval();
    $sensitif = itemInApproval(['content_type' => ContentType::Sensitif]);

    $this->travelTo(CarbonImmutable::parse('2026-12-14 13:59', 'Asia/Jakarta'));
    expect($rutin->isApprovalOverdue())->toBeFalse();

    $this->travelTo(CarbonImmutable::parse('2026-12-14 14:01', 'Asia/Jakarta'));
    expect($rutin->isApprovalOverdue())->toBeTrue()
        ->and($sensitif->isApprovalOverdue())->toBeFalse();
});

/** A complete Marketing & Sales brief (SOP Bab 3-4). */
function completeCommercialBrief(): array
{
    return [
        'client' => 'Brand X', 'objective' => 'Awareness produk baru', 'key_message' => 'Segar setiap pagi',
        'deliverables' => '1 Reels, 3 Story', 'schedule' => '20–27 Desember', 'client_requirements' => 'Logo di detik pertama',
        'sales_pic' => 'Rina (Sales)',
    ];
}
