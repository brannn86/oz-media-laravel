<?php

use App\Models\AboutCard;
use App\Models\CrewMember;
use App\Models\Station;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->station = Station::factory()->create(['slug' => 'oz-bandung']);
});

it('shows the active About cards and crew in order, with their headings', function () {
    AboutCard::factory()->for($this->station)->create(['title' => 'Second', 'sort_order' => 2]);
    AboutCard::factory()->for($this->station)->create(['title' => 'First', 'sort_order' => 1]);
    AboutCard::factory()->for($this->station)->inactive()->create();
    CrewMember::factory()->for($this->station)->create(['name' => 'Rani', 'role' => 'Producer']);
    CrewMember::factory()->for($this->station)->inactive()->create();
    $this->station->update(['crew_heading' => 'Di balik layar']);

    $this->get('/oz-bandung/about')->assertInertia(fn (Assert $page) => $page
        ->component('station/about')
        ->where('cards.heading', null)
        ->where('cards.items.0.title', 'First')
        ->where('cards.items.1.title', 'Second')
        ->has('cards.items', 2)
        ->where('crew.heading', 'Di balik layar')
        ->has('crew.items', 1)
        ->where('crew.items.0.display_name', 'Rani')
        ->where('crew.items.0.role', 'Producer'));
});

it('gives each active About card its own page', function () {
    $card = AboutCard::factory()->for($this->station)->create(['title' => 'Sejarah OZ', 'body' => '<p>Since 1971.</p>']);
    $hidden = AboutCard::factory()->for($this->station)->inactive()->create();

    $this->get("/oz-bandung/about/{$card->slug}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('station/about-card')
        ->where('card.title', 'Sejarah OZ')
        ->where('body', fn (string $body) => str_contains($body, 'Since 1971.')));

    $this->get("/oz-bandung/about/{$hidden->slug}")->assertNotFound();
});

it('hides each About section when it is switched off', function () {
    $card = AboutCard::factory()->for($this->station)->create();
    CrewMember::factory()->for($this->station)->create();

    $this->station->update(['about_cards_enabled' => false, 'crew_enabled' => false]);

    $this->get('/oz-bandung/about')->assertInertia(fn (Assert $page) => $page
        ->where('cards', null)
        ->where('crew', null));
    $this->get("/oz-bandung/about/{$card->slug}")->assertNotFound();
});
