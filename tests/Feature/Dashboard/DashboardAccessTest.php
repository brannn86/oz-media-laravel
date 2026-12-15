<?php

use App\Enums\AdminRole;
use App\Enums\ContentStage;
use App\Enums\DashboardRole;
use App\Filament\Dashboard\Pages\Guide;
use App\Filament\Dashboard\Resources\ContentItems\ContentItemActions;
use App\Filament\Dashboard\Resources\ContentItems\ContentItemResource;
use App\Filament\Dashboard\Resources\ContentItems\Pages\CreateContentItem;
use App\Filament\Dashboard\Resources\ContentItems\Pages\EditContentItem;
use App\Filament\Dashboard\Resources\ContentItems\Pages\ListContentItems;
use App\Filament\Dashboard\Resources\ContentItems\Schemas\ContentItemForm;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Pages\StudioMode;
use App\Models\ContentItem;
use App\Models\Station;
use App\Models\User;
use Database\Seeders\DashboardSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, DashboardSeeder::class]);
    Station::factory()->create(['slug' => 'oz-bandung']);
    config(['broadcasting.default' => 'null']);
    Notification::fake();
});

it('lets a dashboard role with a company mailbox in, in Indonesian', function () {
    $this->actingAs(dashboardUser(DashboardRole::Creator))
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('OZ Dashboard')
        ->assertSee('Konten');

    expect(app()->getLocale())->toBe('id');
});

it('sends guests to the dashboard login', function () {
    $this->get('/dashboard')->assertRedirect('/dashboard/login');
});

it('keeps out everyone without a dashboard role or a company mailbox', function (User $user) {
    $this->actingAs($user)->get('/dashboard')->assertForbidden();
})->with([
    'listener' => fn () => User::factory()->create(['email' => 'fan@ozmedianet.com']),
    'admin staff without a dashboard role' => fn () => User::factory()->create(['email' => 'ed@ozmedianet.com'])->assignRole(AdminRole::Editorial->value),
    'dashboard role, other domain' => fn () => dashboardUser(DashboardRole::DigitalHead, 'head@gmail.com'),
    'look-alike domain' => fn () => dashboardUser(DashboardRole::DigitalHead, 'head@ozmedianet.com.evil.io'),
    'dev, other domain' => fn () => User::factory()->create(['email' => 'dev@example.com'])->assignRole(AdminRole::Dev->value),
]);

it('lets the dev account in', function () {
    $this->actingAs(User::where('email', 'admin@ozmedianet.com')->first())->get('/dashboard')->assertOk();
});

it('keeps dashboard-only users out of the admin and the studio, and gives them no staff powers in chat', function () {
    $creator = dashboardUser(DashboardRole::DigitalHead);

    $this->actingAs($creator)->get(AdminDashboard::getUrl(panel: 'admin'))->assertForbidden();
    $this->actingAs($creator)->get(StudioMode::getUrl(panel: 'studio'))->assertForbidden();
    expect($creator->isStaff())->toBeFalse();
});

it('keeps admin staff who also hold a dashboard role in the admin', function () {
    $user = dashboardUser(DashboardRole::ContentStrategist)->assignRole(AdminRole::SocialMedia->value);

    $this->actingAs($user)->get(AdminDashboard::getUrl(panel: 'admin'))->assertOk();
    $this->actingAs($user)->get('/dashboard')->assertOk();
});

describe('content list', function () {
    beforeEach(function () {
        Filament::setCurrentPanel('dashboard');
        $this->head = dashboardUser(DashboardRole::DigitalHead);
        $this->creator = dashboardUser(DashboardRole::Creator);
        $this->mine = ContentItem::factory()->create(['pic_id' => $this->creator->id, 'approver_id' => $this->head->id]);
        $this->theirs = ContentItem::factory()->create(['pic_id' => $this->head->id, 'approver_id' => $this->head->id]);
    });

    it('shows creators only their own items, even in Semua', function () {
        $this->actingAs($this->creator);

        Livewire::test(ListContentItems::class)
            ->assertCanSeeTableRecords([$this->mine])
            ->assertCanNotSeeTableRecords([$this->theirs]);
        $this->get(ContentItemResource::getUrl('edit', ['record' => $this->theirs]))->assertNotFound();
    });

    it('opens on Tugas Saya and lets the head see everything under Semua', function () {
        $this->actingAs($this->head);

        Livewire::test(ListContentItems::class)
            ->assertCanSeeTableRecords([$this->theirs])
            ->assertCanNotSeeTableRecords([$this->mine])
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([$this->mine, $this->theirs]);
    });

    it('does not let a creator create items or reassign their own', function () {
        $this->actingAs($this->creator);

        $this->get(ContentItemResource::getUrl('create'))->assertForbidden();
        Livewire::test(EditContentItem::class, ['record' => $this->mine->getKey()])
            ->assertFormFieldDisabled('pic_id')
            ->assertFormFieldDisabled('approver_id')
            ->assertFormFieldDisabled('deadline')
            ->assertFormFieldEnabled('drive_url');
    });

    it('lets the creator move their item up to QC, and pull it back, but not pass QC or publish', function () {
        $this->mine->update(['drive_url' => 'https://drive.google.com/x']);
        $this->actingAs($this->creator);

        Livewire::test(EditContentItem::class, ['record' => $this->mine->getKey()])
            ->assertActionHidden('approve')
            ->callAction('move', ['stage' => ContentStage::Qc->value])
            ->assertActionHidden('passQc');
        expect($this->mine->fresh()->stage)->toBe(ContentStage::Qc)
            ->and(ContentItemActions::stageOptions($this->mine->fresh()))->not->toHaveKey(ContentStage::Approval->value);

        // From Approval they may pull it back to fix something, never push it on to Publishing.
        $this->actingAs($this->head);
        $this->mine->refresh()->moveTo(ContentStage::Approval);
        $this->actingAs($this->creator);
        expect($this->mine->fresh()->stage)->toBe(ContentStage::Approval)
            ->and(ContentItemActions::stageOptions($this->mine->fresh()))
            ->toHaveKey(ContentStage::Editing->value)
            ->not->toHaveKey(ContentStage::Publishing->value);
    });

    it('approves and asks for revisions from the table', function () {
        $this->mine->update(['drive_url' => 'https://drive.google.com/x']);
        toApproval($this->mine);
        $this->actingAs($this->head);

        Livewire::test(ListContentItems::class)
            ->set('activeTab', 'approval')
            ->assertCanSeeTableRecords([$this->mine])
            ->callAction(TestAction::make('requestRevision')->table($this->mine), ['note' => 'Audio pecah']);
        expect($this->mine->fresh()->stage)->toBe(ContentStage::Editing);

        toApproval($this->mine->refresh());
        Livewire::test(ListContentItems::class)
            ->set('activeTab', 'approval')
            ->callAction(TestAction::make('approve')->table($this->mine));
        expect($this->mine->fresh()->stage)->toBe(ContentStage::Publishing);
    });

    it('shows a refused move as a notification instead of failing', function () {
        $this->actingAs($this->head);

        Livewire::test(EditContentItem::class, ['record' => $this->mine->getKey()])
            ->callAction('move', ['stage' => ContentStage::Qc->value])
            ->assertNotified('Isi link Google Drive dulu sebelum masuk Quality Control.');

        expect($this->mine->fresh()->stage)->toBe(ContentStage::Planning);
    });

    it('creates an item from the form and logs it', function () {
        $this->actingAs($this->head);

        Livewire::test(CreateContentItem::class)
            ->fillForm([
                'title' => 'Interview penyiar pagi',
                'pillar' => 'on_air',
                'format' => 'Reels',
                'media_type' => 'video',
                'platforms' => ['instagram_feed', 'tiktok'],
                'content_type' => 'rutin',
                'pic_id' => $this->creator->id,
                'approver_id' => $this->head->id,
                'deadline' => now()->addDays(2)->format('Y-m-d H:i'),
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = ContentItem::where('title', 'Interview penyiar pagi')->firstOrFail();
        expect($item->stage)->toBe(ContentStage::Planning)
            ->and($item->department->slug)->toBe('digital')
            ->and($item->stageLogs()->count())->toBe(1);
    });

    it('only offers approvers who may approve the chosen type', function () {
        $this->actingAs($this->head);
        $management = dashboardUser(DashboardRole::Management);

        Livewire::test(CreateContentItem::class)
            ->fillForm(['content_type' => 'sensitif', 'approver_id' => $this->head->id])
            ->call('create')
            ->assertHasFormErrors(['approver_id']);

        expect(ContentItemForm::approvers('sensitif'))
            ->toHaveKey($management->id)
            ->not->toHaveKey($this->head->id);
    });
});

it('shows the user guide to everyone on the dashboard', function () {
    $this->actingAs(dashboardUser(DashboardRole::Creator))
        ->get(Guide::getUrl(panel: 'dashboard'))
        ->assertOk()
        ->assertSee('Aturan yang dijaga sistem')
        ->assertSee('<table>', false);
});
