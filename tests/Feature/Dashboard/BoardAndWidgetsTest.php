<?php

use App\Enums\ContentStage;
use App\Enums\DashboardRole;
use App\Filament\Dashboard\Pages\ContentBoard;
use App\Filament\Dashboard\Widgets\ApprovalQueue;
use App\Filament\Dashboard\Widgets\OverdueContent;
use App\Filament\Dashboard\Widgets\WeeklyOutput;
use App\Models\ContentItem;
use App\Models\Department;
use App\Notifications\Dashboard\ContentItemNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\DashboardSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, DashboardSeeder::class]);
    Filament::setCurrentPanel('dashboard');
    Notification::fake();

    $this->head = dashboardUser(DashboardRole::DigitalHead);
    $this->creator = dashboardUser(DashboardRole::Creator);
    $this->item = ContentItem::factory()->create([
        'title' => 'Klip Music Monday',
        'pic_id' => $this->creator->id,
        'approver_id' => $this->head->id,
        'drive_url' => 'https://drive.google.com/x',
    ]);
});

it('shows each item in its stage column', function () {
    $this->actingAs($this->creator)
        ->get(ContentBoard::getUrl())
        ->assertOk()
        ->assertSee('Papan Konten')
        ->assertSee('Klip Music Monday')
        ->assertSee('Monitoring &amp; Evaluasi', false);
});

it('moves a card through the same rules as the item page', function () {
    $this->actingAs($this->creator);

    Livewire::test(ContentBoard::class)->call('moveItem', $this->item->id, 'qc')->assertNotified('Dipindah ke Quality Control');
    expect($this->item->fresh()->stage)->toBe(ContentStage::Qc);

    // Only a QC reviewer passes QC.
    Livewire::test(ContentBoard::class)->call('moveItem', $this->item->id, 'approval')
        ->assertNotified('Anda tidak bisa memindahkan konten ini ke Approval.');
    $this->actingAs($this->head);
    Livewire::test(ContentBoard::class)->call('moveItem', $this->item->id, 'approval')->assertNotified('Dipindah ke Approval');
    expect($this->item->fresh()->stage)->toBe(ContentStage::Approval);

    // Creators can't go past Approval, and nobody publishes by dragging.
    $this->actingAs($this->creator);
    Livewire::test(ContentBoard::class)->call('moveItem', $this->item->id, 'publishing')
        ->assertNotified('Anda tidak bisa memindahkan konten ini ke Publishing.');
    $this->actingAs($this->head);
    Livewire::test(ContentBoard::class)->call('moveItem', $this->item->id, 'publishing')
        ->assertNotified('Konten belum disetujui, jadi belum bisa masuk ke Publishing.');

    expect($this->item->fresh()->stage)->toBe(ContentStage::Approval);
});

it('never shows or moves other people\'s items for a creator', function () {
    $other = ContentItem::factory()->create(['title' => 'Punya orang lain', 'pic_id' => $this->head->id]);
    $this->actingAs($this->creator);

    $this->get(ContentBoard::getUrl())->assertDontSee('Punya orang lain');
    Livewire::test(ContentBoard::class)->call('moveItem', $other->id, 'production')->assertNotFound();
    expect($other->fresh()->stage)->toBe(ContentStage::Planning);
});

it('lists overdue items on the home page', function () {
    $this->item->update(['deadline' => now()->subDay()]);
    $done = ContentItem::factory()->create(['title' => 'Sudah tayang', 'deadline' => now()->subDay(), 'pic_id' => $this->creator->id]);
    $done->forceFill(['stage' => ContentStage::Publishing, 'approved_at' => now()])->save();

    $this->actingAs($this->head);
    Livewire::test(OverdueContent::class)
        ->assertCanSeeTableRecords([$this->item])
        ->assertCanNotSeeTableRecords([$done]);
});

it('flags approvals past their SLA', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 09:00', 'Asia/Jakarta'));
    $this->actingAs($this->head);
    toApproval($this->item);

    $this->travelTo(CarbonImmutable::parse('2026-12-14 15:00', 'Asia/Jakarta'));
    Livewire::test(ApprovalQueue::class)
        ->assertCanSeeTableRecords([$this->item])
        ->assertSee('Lewat SLA');
});

it('shows the widgets on the dashboard home', function () {
    $this->actingAs($this->head)->get('/dashboard')
        ->assertSeeLivewire(OverdueContent::class)
        ->assertSeeLivewire(ApprovalQueue::class);
});

it('reminds the PIC the day before the deadline, once, and not for published items', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00', 'Asia/Jakarta'));
    $this->item->update(['deadline' => CarbonImmutable::parse('2026-12-15 16:00', 'Asia/Jakarta')]);
    ContentItem::factory()->create(['pic_id' => $this->creator->id, 'deadline' => CarbonImmutable::parse('2026-12-16 10:00', 'Asia/Jakarta')]);
    Notification::fake();

    $this->artisan('oz:content-deadlines')->assertSuccessful();

    Notification::assertSentToTimes($this->creator, ContentItemNotification::class, 1);
    Notification::assertSentTo($this->creator, ContentItemNotification::class, fn ($n) => $n->kind === ContentItemNotification::DEADLINE && $n->item->is($this->item));
});

it('counts this week\'s output per platform against the SOP targets', function () {
    $this->actingAs($this->head);
    $publish = function (array $platforms, string $at): ContentItem {
        $this->travelTo(CarbonImmutable::parse($at, 'Asia/Jakarta'));
        $item = ContentItem::factory()->create(['platforms' => $platforms, 'drive_url' => 'https://drive.google.com/x', 'approver_id' => $this->head->id]);
        toApproval($item);
        $item->refresh()->approve($this->head);

        return $item;
    };

    $publish(['instagram_feed', 'tiktok'], '2026-12-14 10:00');  // Monday this week
    $reapproved = $publish(['instagram_feed'], '2026-12-15 10:00');
    $publish(['tiktok'], '2026-12-13 20:00');                     // last Sunday: not this week
    $publish(['youtube'], '2026-12-02 10:00');                    // long-form counts per month

    // Re-approved after a substantial edit: still one piece of output.
    $this->travelTo(CarbonImmutable::parse('2026-12-16 09:00', 'Asia/Jakarta'));
    $reapproved->refresh()->update(['caption' => 'Caption baru']);
    $reapproved->refresh()->approve($this->head);

    expect(WeeklyOutput::counts(Department::query()->where('slug', Department::DIGITAL)->sole()))->toBe([
        'instagram_feed' => 2, 'instagram_story' => 0, 'tiktok' => 1, 'youtube' => 1, 'youtube_shorts' => 0, 'website' => 0,
    ]);

    Livewire::test(WeeklyOutput::class)
        ->assertSee('Output minggu ini')
        ->assertSee('2 / 5–7')
        ->assertSee('target 2–4/bulan')
        ->assertSee('dihitung per konten, bukan per frame');
});
