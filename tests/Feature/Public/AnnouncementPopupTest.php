<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Announcements\AnnouncementResource;
use App\Models\Announcement;
use App\Models\Station;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Station::factory()->create(['slug' => 'oz-bandung']);
});

it('shares no announcement when none is active', function () {
    Announcement::factory()->inactive()->create();

    $this->get('/oz-bandung')->assertInertia(fn (Assert $page) => $page->where('announcement', null));
});

it('shares the newest active announcement on every public page', function () {
    Announcement::factory()->create(['title' => 'Old']);
    $new = Announcement::factory()->create(['title' => 'Website baru!', 'body' => '<p>Login pakai Google.</p>', 'show_login_button' => true]);

    foreach (['/', '/oz-bandung'] as $url) {
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('announcement.id', $new->id)
            ->where('announcement.title', 'Website baru!')
            ->where('announcement.show_login_button', true)
            ->where('announcement.body', fn (string $body) => str_contains($body, 'Login pakai Google.'))
            ->has('announcement.google_sign_in'));
    }
});

it('picks up admin changes despite the cache', function () {
    $announcement = Announcement::factory()->create(['title' => 'First']);
    $this->get('/oz-bandung')->assertInertia(fn (Assert $page) => $page->where('announcement.title', 'First'));

    $announcement->update(['is_active' => false]);
    $this->get('/oz-bandung')->assertInertia(fn (Assert $page) => $page->where('announcement', null));

    $next = Announcement::factory()->create(['title' => 'Second']);
    $this->get('/oz-bandung')->assertInertia(fn (Assert $page) => $page->where('announcement.id', $next->id));
});

it('lets only dev manage announcements', function (AdminRole $role, bool $allowed) {
    $this->seed(RolesAndPermissionsSeeder::class);
    $user = User::factory()->create();
    $user->assignRole($role->value);

    $response = $this->actingAs($user)->get(AnnouncementResource::getUrl('index'));

    $allowed ? $response->assertOk() : $response->assertForbidden();
})->with([
    'dev' => [AdminRole::Dev, true],
    'editorial' => [AdminRole::Editorial, false],
    'social media' => [AdminRole::SocialMedia, false],
]);
