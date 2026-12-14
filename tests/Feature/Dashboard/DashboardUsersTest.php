<?php

use App\Enums\AdminRole;
use App\Enums\ContentType;
use App\Enums\DashboardRole;
use App\Filament\Dashboard\Resources\Users\Pages\CreateUser;
use App\Filament\Dashboard\Resources\Users\Pages\EditUser;
use App\Filament\Dashboard\Resources\Users\Pages\ListUsers;
use App\Filament\Dashboard\Resources\Users\UserResource;
use App\Models\Department;
use App\Models\User;
use App\Notifications\Dashboard\DashboardInvitation;
use Database\Seeders\DashboardSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, DashboardSeeder::class]);
    Filament::setCurrentPanel('dashboard');
    Notification::fake();

    $this->head = dashboardUser(DashboardRole::DigitalHead);
    $this->digital = Department::where('slug', Department::DIGITAL)->value('id');
    $this->actingAs($this->head);
});

function invite(array $data): Testable
{
    return Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Intern Baru', 'departments' => [test()->digital], ...$data])
        ->call('create');
}

it('invites a company address and emails a working set-password link', function () {
    invite(['email' => 'Intern@OZMediaNet.com', 'dashboard_roles' => ['creator']])->assertHasNoFormErrors();

    $user = User::where('email', 'intern@ozmedianet.com')->firstOrFail();
    expect($user->hasRole('creator'))->toBeTrue()
        ->and($user->departments->pluck('slug')->all())->toBe(['digital'])
        ->and($user->isDashboardUser())->toBeTrue();

    Notification::assertSentTo($user, DashboardInvitation::class, function (DashboardInvitation $invite) use ($user) {
        $url = $invite->toMail($user)->actionUrl;

        return str_contains($url, '/dashboard/password-reset/reset')
            && Password::broker('dashboard')->tokenExists($user, $invite->token);
    });
});

it('refuses any other domain at creation', function (string $email) {
    invite(['email' => $email, 'dashboard_roles' => ['creator']])->assertHasFormErrors(['email']);

    expect(User::where('email', $email)->exists())->toBeFalse();
    Notification::assertNothingSent();
})->with(['someone@gmail.com', 'a@ozmedianet.com.evil.io', 'a@mail.ozmedianet.co']);

it('lists only dashboard staff, never listeners or admin-only accounts', function () {
    $listener = User::factory()->create(['email' => 'fan@ozmedianet.com']);
    $editorial = User::factory()->create(['email' => 'ed@ozmedianet.com'])->assignRole(AdminRole::Editorial->value);

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$this->head])
        ->assertCanNotSeeTableRecords([$listener, $editorial]);
});

it('is for the head only', function (DashboardRole $role) {
    $this->actingAs(dashboardUser($role))->get(UserResource::getUrl('index'))->assertForbidden();
})->with([DashboardRole::Management, DashboardRole::ContentStrategist, DashboardRole::Creator]);

it('changes dashboard roles without touching admin roles, and deactivates by unticking all', function () {
    $user = dashboardUser(DashboardRole::Creator)->assignRole(AdminRole::SocialMedia->value);

    Livewire::test(EditUser::class, ['record' => $user->getKey()])
        ->assertFormSet(['dashboard_roles' => ['creator']])
        ->fillForm(['dashboard_roles' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    $user->refresh();
    expect($user->getRoleNames()->all())->toBe([AdminRole::SocialMedia->value])
        ->and($user->isDashboardUser())->toBeFalse();
    $this->actingAs($user)->get('/dashboard')->assertForbidden();
});

it('lets the head delegate only approval rights they hold, and not hand out management', function () {
    $user = dashboardUser(DashboardRole::ContentStrategist);

    expect(UserResource::delegableApprovals())->not->toHaveKey(ContentType::Sensitif->permission())
        ->and(UserResource::assignableRoles())->not->toHaveKey('management');

    Livewire::test(EditUser::class, ['record' => $user->getKey()])
        ->fillForm(['dashboard_roles' => ['management', 'content_strategist']])
        ->call('save');
    expect($user->fresh()->hasRole('management'))->toBeFalse();

    Livewire::test(EditUser::class, ['record' => $user->getKey()])
        ->fillForm(['approval_permissions' => [ContentType::Rutin->permission()]])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($user->fresh()->can(ContentType::Rutin->permission()))->toBeTrue();

    Livewire::test(EditUser::class, ['record' => $user->getKey()])
        ->fillForm(['approval_permissions' => []])
        ->call('save');
    expect($user->fresh()->can(ContentType::Rutin->permission()))->toBeFalse();
});

it('sends no reset link to someone who cannot use the dashboard', function () {
    Notification::fake();
    auth()->logout();
    User::factory()->create(['email' => 'fan@ozmedianet.com']);

    Livewire::test(RequestPasswordReset::class)
        ->fillForm(['email' => 'fan@ozmedianet.com'])
        ->call('request');

    Notification::assertNothingSent();
});
