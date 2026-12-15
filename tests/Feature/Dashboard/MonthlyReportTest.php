<?php

use App\Enums\ContentPlatform;
use App\Enums\ContentStage;
use App\Enums\ContentType;
use App\Enums\DashboardRole;
use App\Enums\MetricChannel;
use App\Enums\ReportStatus;
use App\Filament\Dashboard\Resources\MonthlyReports\MonthlyReportResource;
use App\Filament\Dashboard\Resources\MonthlyReports\Pages\CreateMonthlyReport;
use App\Filament\Dashboard\Resources\MonthlyReports\Pages\EditMonthlyReport;
use App\Filament\Dashboard\Resources\MonthlyReports\Pages\ViewMonthlyReport;
use App\Filament\Dashboard\Resources\PlatformMetrics\Pages\ManagePlatformMetrics;
use App\Models\ContentItem;
use App\Models\Department;
use App\Models\MonthlyReport;
use App\Models\PlatformMetric;
use App\Notifications\Dashboard\MonthlyReportNotification;
use App\Support\MonthlyReportFigures;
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

    $this->digital = Department::where('slug', Department::DIGITAL)->value('id');
    $this->head = dashboardUser(DashboardRole::DigitalHead);
    $this->management = dashboardUser(DashboardRole::Management);
    $this->analyst = dashboardUser(DashboardRole::DigitalAnalyst);
});

function at(string $time): void
{
    test()->travelTo(CarbonImmutable::parse($time, 'Asia/Jakarta'));
}

/** Creates an item, sends it to Approval at $askedAt and (optionally) approves it at $approvedAt. */
function workedItem(array $attributes, string $askedAt, ?string $approvedAt = null): ContentItem
{
    at($askedAt);
    test()->actingAs(test()->head);
    $item = ContentItem::factory()->create(['drive_url' => 'https://drive.google.com/x', 'approver_id' => test()->head->id, ...$attributes]);
    toApproval($item);

    if ($approvedAt) {
        at($approvedAt);
        $item->refresh()->approve($item->content_type === ContentType::Sensitif ? test()->management : test()->head);
    }

    return $item;
}

it('works out production, timeliness and approval SLA from the stage log', function () {
    // Monday 2 November 2026. Rutin SLA = 4 working hours.
    workedItem(['title' => 'A', 'deadline' => '2026-11-10 17:00', 'platforms' => [ContentPlatform::InstagramFeed->value]],
        '2026-11-02 09:00', '2026-11-02 11:00');                     // on time, within SLA
    workedItem(['title' => 'B', 'deadline' => '2026-11-03 10:00', 'platforms' => [ContentPlatform::TikTok->value, ContentPlatform::InstagramFeed->value]],
        '2026-11-02 12:00', '2026-11-04 10:00');                     // late, SLA missed (due 16:00)
    workedItem(['title' => 'C', 'deadline' => '2026-11-20 17:00', 'content_type' => ContentType::Sensitif, 'platforms' => [ContentPlatform::Website->value]],
        '2026-11-05 10:00', '2026-11-06 10:00');                     // no SLA for sensitive content
    workedItem(['title' => 'E', 'deadline' => '2026-11-30 17:00'], '2026-11-06 10:00');   // produced, not published
    workedItem(['title' => 'Desember', 'deadline' => '2026-12-10 17:00'], '2026-12-01 10:00', '2026-12-01 11:00');

    $figures = MonthlyReportFigures::for($this->digital, CarbonImmutable::parse('2026-11-01'));

    expect($figures)
        ->produced->toBe(4)
        ->published->toBe(3)
        ->on_time->toBe(['count' => 2, 'total' => 3, 'percent' => 66.7])
        ->approval_sla->toBe(['count' => 1, 'total' => 2, 'percent' => 50.0])
        ->by_platform->toBe(['Instagram Feed/Reels' => 2, 'TikTok' => 1, 'Website' => 1])
        ->revised->toBe(['count' => 0, 'total' => 3, 'percent' => 0.0])
        ->qc_pass->toBe(['count' => 4, 'total' => 4, 'percent' => 100.0]);
});

it('counts produced items that passed QC without a fix', function () {
    at('2026-11-02 09:00');
    $this->actingAs($this->head);
    $item = ContentItem::factory()->create(['drive_url' => 'https://drive.google.com/x', 'approver_id' => $this->head->id]);
    $item->moveTo(ContentStage::Qc);
    $item->refresh()->requestQcFix($this->head, 'Warna logo salah');
    toApproval($item->refresh());
    workedItem(['deadline' => '2026-11-30 17:00'], '2026-11-03 09:00');

    expect(MonthlyReportFigures::for($this->digital, CarbonImmutable::parse('2026-11-01'))['qc_pass'])
        ->toBe(['count' => 1, 'total' => 2, 'percent' => 50.0]);
});

it('counts published items that needed a revision', function () {
    $item = workedItem(['deadline' => '2026-11-30 17:00'], '2026-11-02 09:00');
    $item->refresh()->requestRevision($this->head, 'Logo terlalu kecil');
    toApproval($item->refresh());
    $item->refresh()->approve($this->head);
    workedItem(['deadline' => '2026-11-30 17:00'], '2026-11-03 09:00', '2026-11-03 10:00');

    expect(MonthlyReportFigures::for($this->digital, CarbonImmutable::parse('2026-11-01'))['revised'])
        ->toBe(['count' => 1, 'total' => 2, 'percent' => 50.0]);
});

it('counts an item only in the month it was first published, even after a re-approval', function () {
    $item = workedItem(['deadline' => '2026-11-30 17:00'], '2026-11-02 09:00', '2026-11-02 10:00');
    at('2026-12-02 09:00');
    $item->refresh()->update(['caption' => 'Caption baru']); // back to Approval
    $item->refresh()->approve($this->head);

    expect(MonthlyReportFigures::for($this->digital, CarbonImmutable::parse('2026-11-01'))['published'])->toBe(1)
        ->and(MonthlyReportFigures::for($this->digital, CarbonImmutable::parse('2026-12-01'))['published'])->toBe(0);
});

it('works out growth, engagement rate and average watch time per account (SOP Bab 10-3)', function () {
    PlatformMetric::create(['month' => '2026-10-01', 'channel' => MetricChannel::Instagram, 'followers' => 1000]);
    PlatformMetric::create(['month' => '2026-11-01', 'channel' => MetricChannel::Instagram, 'followers' => 1200, 'reach' => 1000, 'engagement' => 50, 'views' => 600, 'watch_time_minutes' => 100]);
    PlatformMetric::create(['month' => '2026-11-01', 'channel' => MetricChannel::TikTok, 'followers' => 300, 'reach' => 0]);

    $channels = collect(MonthlyReportFigures::for($this->digital, CarbonImmutable::parse('2026-11-01'))['channels'])->keyBy('channel');

    expect($channels['Instagram'])->growth->toBe(200)->growth_percent->toBe(20.0)->engagement_rate->toBe(5.0)->average_watch_seconds->toBe(10)
        ->and($channels['TikTok'])->growth->toBeNull()->growth_percent->toBeNull()->engagement_rate->toBeNull()->average_watch_seconds->toBeNull();
});

it('runs the report from draft to approval, freezing the figures', function () {
    at('2026-12-02 10:00');
    PlatformMetric::create(['month' => '2026-11-01', 'channel' => MetricChannel::Instagram, 'followers' => 1200]);

    // The analyst drafts it but cannot submit.
    $this->actingAs($this->analyst);
    Livewire::test(CreateMonthlyReport::class)
        ->fillForm(['month' => '2026-11-01'])
        ->call('create')
        ->assertHasNoFormErrors();
    $report = MonthlyReport::firstOrFail();
    // The month comes back as the same month (a UTC shift once turned 1 Nov into 31 Oct).
    Livewire::test(EditMonthlyReport::class, ['record' => $report->getKey()])
        ->assertFormSet(['month' => '2026-11-01'])
        ->assertActionHidden('submit');

    // The Head can't submit without the narrative.
    $this->actingAs($this->head);
    Livewire::test(EditMonthlyReport::class, ['record' => $report->getKey()])
        ->callAction('submit')
        ->assertNotified('Lengkapi dulu: Kenapa berhasil, Kenapa belum berhasil, Rencana bulan depan.');
    expect($report->fresh()->status)->toBe(ReportStatus::Draft);

    // Unsaved narrative on screen is saved and submitted together.
    Livewire::test(EditMonthlyReport::class, ['record' => $report->getKey()])
        ->fillForm(['why_worked' => 'Reels interview ramai', 'why_not' => 'TikTok sepi', 'next_month_plan' => 'Fokus TikTok'])
        ->callAction('submit');

    $report->refresh();
    expect($report->status)->toBe(ReportStatus::Submitted)
        ->and($report->submitted_by)->toBe($this->head->id)
        ->and($report->figures['channels'][0]['followers'])->toBe(1200);
    Notification::assertSentTo($this->management, MonthlyReportNotification::class, fn ($n) => $n->kind === MonthlyReportNotification::SUBMITTED);

    // Frozen: later changes don't move a submitted report, and nobody edits it.
    PlatformMetric::first()->update(['followers' => 9999]);
    expect($report->fresh()->currentFigures()['channels'][0]['followers'])->toBe(1200);
    $this->get(MonthlyReportResource::getUrl('edit', ['record' => $report]))->assertForbidden();

    // Management sends it back, then approves the second try.
    $this->actingAs($this->management);
    Livewire::test(ViewMonthlyReport::class, ['record' => $report->getKey()])
        ->callAction('returnForRevision', ['note' => 'Tambahkan data leads']);
    expect($report->fresh())->status->toBe(ReportStatus::Draft)->figures->toBeNull()->revision_note->toBe('Tambahkan data leads');
    Notification::assertSentTo($this->head, MonthlyReportNotification::class, fn ($n) => $n->kind === MonthlyReportNotification::RETURNED);

    $this->actingAs($this->head);
    Livewire::test(EditMonthlyReport::class, ['record' => $report->getKey()])->fillForm(['leads_count' => 4])->callAction('submit');
    $this->actingAs($this->management);
    Livewire::test(ViewMonthlyReport::class, ['record' => $report->getKey()])->callAction('approve');

    expect($report->fresh())->status->toBe(ReportStatus::Approved)->approved_by->toBe($this->management->id)
        ->figures->toHaveKey('channels');
});

it('allows one report per department and month', function () {
    MonthlyReport::create(['department_id' => $this->digital, 'month' => '2026-11-01']);
    at('2026-12-02 10:00');
    $this->actingAs($this->head);

    Livewire::test(CreateMonthlyReport::class)
        ->fillForm(['month' => '2026-11-01'])
        ->call('create')
        ->assertHasFormErrors(['month']);
});

it('prints the report for readers, not for creators', function () {
    $report = MonthlyReport::create(['department_id' => $this->digital, 'month' => '2026-11-01', 'why_worked' => 'Kolaborasi kampus']);
    $url = route('filament.dashboard.monthly-reports.print', $report);

    $this->actingAs($this->management)->get($url)
        ->assertOk()
        ->assertSee('Laporan Bulanan Digital — November 2026')
        ->assertSee('Kolaborasi kampus')
        ->assertSee('angka sementara');
    $this->actingAs(dashboardUser(DashboardRole::Creator))->get($url)->assertForbidden();
});

it('keeps the report menus to the roles that use them', function (DashboardRole $role, bool $reports, bool $enterMetrics) {
    $this->actingAs(dashboardUser($role));

    $this->get(MonthlyReportResource::getUrl('index'))->assertStatus($reports ? 200 : 403);
    if ($reports) {
        Livewire::test(ManagePlatformMetrics::class)->{$enterMetrics ? 'assertActionVisible' : 'assertActionHidden'}('create');
    }
})->with([
    'management' => [DashboardRole::Management, true, false],
    'head' => [DashboardRole::DigitalHead, true, true],
    'analyst' => [DashboardRole::DigitalAnalyst, true, true],
    'strategist' => [DashboardRole::ContentStrategist, true, false],
    'creator' => [DashboardRole::Creator, false, false],
]);

it('lets the analyst enter figures once per account and month', function () {
    $this->actingAs($this->analyst);
    $data = ['month' => now()->startOfMonth()->subMonth()->format('Y-m-d'), 'channel' => 'instagram', 'followers' => 1500, 'reach' => 800, 'engagement' => 40];

    Livewire::test(ManagePlatformMetrics::class)->callAction('create', $data)->assertHasNoActionErrors();
    Livewire::test(ManagePlatformMetrics::class)->callAction('create', $data)->assertHasActionErrors(['channel' => 'unique']);

    expect(PlatformMetric::sole())->entered_by->toBe($this->analyst->id)->engagementRate()->toBe(5.0);
});
