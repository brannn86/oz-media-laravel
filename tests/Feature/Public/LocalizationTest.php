<?php

use App\Enums\AdminRole;
use App\Filament\Resources\Programs\ProgramResource;
use App\Models\User;
use Database\Seeders\OzBandungSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, OzBandungSeeder::class]);
    // phpunit.xml pins the site to English for the other tests; this is the real default.
    config(['oz.locale' => 'id']);
});

it('serves the public site in Indonesian by default', function () {
    $this->get('/oz-bandung/programs')
        ->assertSee('<html lang="id"', false)
        // From the dictionary, so editing the wording doesn't break the test.
        ->assertInertia(fn (Assert $page) => $page->where(
            'meta.description',
            __('The weekly :station schedule, every show and every host.', ['station' => 'OZ Bandung'], 'id'),
        ));

    expect(__('The weekly :station schedule, every show and every host.', [], 'id'))
        ->not->toBe('The weekly :station schedule, every show and every host.');
});

it('serves English to visitors who switched', function () {
    $this->withUnencryptedCookie('locale', 'en')
        ->get('/oz-bandung/programs')
        ->assertSee('<html lang="en"', false)
        ->assertInertia(fn (Assert $page) => $page->where('meta.title', 'Programs | OZ Bandung'));
});

it('remembers the switch and goes back to the page', function () {
    $this->from('/oz-bandung/news')
        ->get('/locale/en')
        ->assertRedirect('/oz-bandung/news')
        ->assertPlainCookie('locale', 'en');

    $this->get('/locale/fr')->assertNotFound();
});

it('answers validation in the visitor language', function () {
    $this->post('/register', [])
        ->assertSessionHasErrors(['email' => 'Email wajib diisi.']);
});

it('keeps the admin panel in English', function () {
    $admin = User::factory()->create();
    $admin->assignRole(AdminRole::Dev->value);

    $this->actingAs($admin)
        ->get(ProgramResource::getUrl('index'))
        ->assertOk()
        ->assertSee('lang="en"', false)
        ->assertDontSee('lang="id"', false);
});
