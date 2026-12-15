<?php

use App\Enums\ContentPlatform;
use App\Enums\ContentStage;
use App\Enums\DashboardRole;
use App\Enums\MediaType;
use App\Enums\ReportStatus;
use App\Filament\Dashboard\Pages\ContentBoard;
use App\Filament\Dashboard\Pages\ContentCalendar;
use App\Filament\Dashboard\Pages\TargetSettings;
use App\Filament\Dashboard\Resources\ContentItems\ContentItemActions;
use App\Filament\Dashboard\Widgets\WeeklyOutput;
use App\Models\ContentItem;
use App\Models\Department;
use App\Models\MonthlyReport;
use App\Notifications\Dashboard\ReportReminderNotification;
use App\Support\WorkingHours;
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

    $this->digital = Department::query()->where('slug', Department::DIGITAL)->sole();
    $this->head = dashboardUser(DashboardRole::DigitalHead);
    $this->analyst = dashboardUser(DashboardRole::DigitalAnalyst);
    $this->creator = dashboardUser(DashboardRole::Creator);
});

function at2(string $time): void
{
    test()->travelTo(CarbonImmutable::parse($time, 'Asia/Jakarta'));
}

describe('targets (SOP Tim Digital Bab 2-1, 6-2)', function () {
    it('starts from the SOP and lets the Head change targets, versions and day themes', function () {
        expect($this->digital->platformTarget(ContentPlatform::TikTok))->toBe(['min' => 5, 'max' => 7, 'period' => 'week'])
            ->and($this->digital->versionsTarget())->toBe(5)
            ->and($this->digital->dayThemes()[1]['title'])->toBe('Music Monday');

        $this->actingAs($this->head);
        Livewire::test(TargetSettings::class)
            ->assertSchemaStateSet(['targets.tiktok.min' => 5, 'versions_target' => 5, 'day_themes.1.title' => 'Music Monday'])
            ->fillForm([
                'targets.tiktok.min' => 3, 'targets.tiktok.max' => 4, 'targets.tiktok.period' => 'week',
                'targets.podcast.min' => 2, 'targets.podcast.max' => 4, 'targets.podcast.period' => 'month',
                'targets.website.min' => null,
                'versions_target' => 6,
                'day_themes.1.title' => 'Musik Senin',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $digital = $this->digital->fresh();
        expect($digital->platformTarget(ContentPlatform::TikTok))->toBe(['min' => 3, 'max' => 4, 'period' => 'week'])
            ->and($digital->platformTarget(ContentPlatform::Podcast))->toBe(['min' => 2, 'max' => 4, 'period' => 'month'])
            ->and($digital->platformTarget(ContentPlatform::Website))->toBeNull()
            ->and($digital->versionsTarget())->toBe(6)
            ->and($digital->dayThemes()[1]['title'])->toBe('Musik Senin')
            ->and(array_keys(WeeklyOutput::targets($digital)))->toContain('podcast')->not->toContain('website');

        Livewire::test(TargetSettings::class)->callAction('reset');
        expect($this->digital->fresh()->settings)->toBeNull();
    });

    it('refuses a maximum below the minimum', function () {
        $this->actingAs($this->head);

        Livewire::test(TargetSettings::class)
            ->fillForm(['targets.tiktok.min' => 5, 'targets.tiktok.max' => 2])
            ->call('save')
            ->assertHasFormErrors(['targets.tiktok.max']);
    });

    it('is for the Head only', function () {
        $this->actingAs($this->creator)->get(TargetSettings::getUrl(panel: 'dashboard'))->assertForbidden();
        $this->actingAs($this->analyst)->get(TargetSettings::getUrl(panel: 'dashboard'))->assertForbidden();
    });
});

describe('content calendar', function () {
    it('shows the week by publish time with the day themes, and what still has no publish time', function () {
        at2('2026-12-16 09:00'); // Wednesday
        $mine = ContentItem::factory()->create(['title' => 'Playlist minggu ini', 'pic_id' => $this->creator->id, 'publish_at' => '2026-12-14 19:00']);
        $theirs = ContentItem::factory()->create(['title' => 'Bukan punya saya', 'pic_id' => $this->head->id, 'publish_at' => '2026-12-14 20:00']);
        ContentItem::factory()->create(['title' => 'Minggu depan', 'pic_id' => $this->creator->id, 'publish_at' => '2026-12-21 10:00']);
        ContentItem::factory()->create(['title' => 'Tanpa jadwal', 'pic_id' => $this->creator->id, 'deadline' => '2026-12-18 17:00']);
        $this->actingAs($this->creator);

        $page = Livewire::test(ContentCalendar::class)
            ->assertSee('Music Monday')
            ->assertSee('Weekly Recap')
            ->assertSee('Playlist minggu ini')
            ->assertDontSee('Bukan punya saya')
            ->assertDontSee('Minggu depan')
            ->assertSee('Belum ada jadwal tayang')
            ->assertSee('Tanpa jadwal');
        expect($page->instance()->days[1]['items']->pluck('id')->all())->toBe([$mine->id]);

        $page->call('nextWeek')->assertSee('Minggu depan')->assertDontSee('Playlist minggu ini')
            ->call('thisWeek')->assertSee('Playlist minggu ini');
    });
});

describe('report reminders (SOP Tim Digital Bab 4, 10-2)', function () {
    it('sends the weekly report on Monday to the Head and the Analyst, with last week\'s numbers', function () {
        at2('2026-12-14 08:00'); // Monday

        $this->artisan('oz:report-reminders')->assertSuccessful();

        Notification::assertSentTo([$this->head, $this->analyst], ReportReminderNotification::class,
            fn ($n) => $n->kind === ReportReminderNotification::WEEKLY && $n->data['week'] === '07 Des – 13 Des 2026'
                && collect($n->data['lines'])->contains(fn (string $line) => str_starts_with($line, 'TikTok: 0 tayang')));
        Notification::assertNotSentTo($this->creator, ReportReminderNotification::class);
    });

    it('starts the monthly report on the 1st working day and reminds on the 5th until it is submitted', function () {
        at2('2026-12-01 08:00'); // Tuesday, 1st working day
        $this->artisan('oz:report-reminders');
        Notification::assertSentTo($this->head, ReportReminderNotification::class,
            fn ($n) => $n->kind === ReportReminderNotification::MONTH_START && $n->data['month'] === 'November 2026'
                && $n->data['due'] === 'Senin, 07 Desember 2026');

        at2('2026-12-07 08:00'); // 5th working day
        Notification::fake();
        $this->artisan('oz:report-reminders');
        Notification::assertSentTo($this->analyst, ReportReminderNotification::class, fn ($n) => $n->kind === ReportReminderNotification::MONTH_DUE);

        MonthlyReport::query()->forceCreate(['department_id' => $this->digital->id, 'month' => '2026-11-01', 'status' => ReportStatus::Submitted]);
        Notification::fake();
        $this->artisan('oz:report-reminders');
        Notification::assertNotSentTo($this->head, ReportReminderNotification::class, fn ($n) => $n->kind === ReportReminderNotification::MONTH_DUE);
    });

    it('stays quiet at the weekend and on other days', function () {
        foreach (['2026-12-12 08:00', '2026-12-16 08:00'] as $time) {
            at2($time);
            $this->artisan('oz:report-reminders');
        }

        Notification::assertNothingSent();
    });

    it('counts working days for the deadline', function () {
        expect(WorkingHours::nthWorkingDayOfMonth(CarbonImmutable::parse('2026-12-20'), 5)->toDateString())->toBe('2026-12-07')
            ->and(WorkingHours::nthWorkingDayOfMonth(CarbonImmutable::parse('2026-11-20'), 1)->toDateString())->toBe('2026-11-02')
            ->and(WorkingHours::workingDaysBetween(CarbonImmutable::parse('2026-12-18'), CarbonImmutable::parse('2026-12-21')))->toBe(1);
    });
});

describe('brief lead time (SOP Tim Digital Bab 4)', function () {
    it('warns when a video brief comes in less than 7 working days before publishing', function () {
        at2('2026-12-14 09:00'); // Monday
        $this->actingAs($this->head);
        $video = ContentItem::factory()->create(['media_type' => MediaType::Video, 'publish_at' => '2026-12-21 10:00', 'pic_id' => $this->creator->id]);
        $design = ContentItem::factory()->create(['media_type' => MediaType::Design, 'publish_at' => '2026-12-21 10:00']);
        $article = ContentItem::factory()->create(['media_type' => MediaType::Article, 'publish_at' => '2026-12-15 10:00']);

        expect($video->briefLeadWarning())->toBe('Tinggal 5 hari kerja sampai tayang dan brief belum masuk. SOP: brief Video minimal 7 hari kerja sebelum tayang.')
            ->and($design->briefLeadWarning())->toBeNull()
            ->and($article->briefLeadWarning())->toBeNull();

        at2('2026-12-16 09:00');
        Livewire::test(ContentBoard::class)->call('moveItem', $video->id, 'brief')
            ->assertNotified('Brief mepet');
        expect($video->fresh()->briefLeadWarning())->toStartWith('Brief masuk 3 hari kerja sebelum tayang.');
    });

    it('is satisfied by a brief that came in early, and stops warning once published', function () {
        at2('2026-12-01 09:00');
        $this->actingAs($this->head);
        $item = ContentItem::factory()->create(['media_type' => MediaType::Video, 'publish_at' => '2026-12-21 10:00', 'drive_url' => 'https://drive.google.com/x', 'approver_id' => $this->head->id]);
        ContentItemActions::moveTo($item, ContentStage::Brief);

        at2('2026-12-18 09:00');
        expect($item->fresh()->briefLeadWarning())->toBeNull();

        $late = ContentItem::factory()->create(['media_type' => MediaType::Video, 'publish_at' => '2026-12-21 10:00', 'drive_url' => 'https://drive.google.com/x', 'approver_id' => $this->head->id]);
        expect($late->briefLeadWarning())->not->toBeNull();
        toApproval($late);
        $late->refresh()->approve($this->head);
        expect($late->fresh()->briefLeadWarning())->toBeNull();
    });
});
