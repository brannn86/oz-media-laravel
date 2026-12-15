<?php

use App\Enums\ContentPlatform;
use App\Enums\ContentStage;
use App\Enums\DashboardRole;
use App\Filament\Dashboard\Resources\Productions\Pages\CreateProduction;
use App\Filament\Dashboard\Resources\Productions\Pages\EditProduction;
use App\Filament\Dashboard\Resources\Productions\ProductionResource;
use App\Filament\Dashboard\Resources\Productions\RelationManagers\VersionsRelationManager;
use App\Models\ContentItem;
use App\Models\Department;
use App\Models\Production;
use App\Support\MonthlyReportFigures;
use Carbon\CarbonImmutable;
use Database\Seeders\DashboardSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/* SOP Tim Produksi Bab 4-2: one production, many versions; Bab 12-4: versions per production. */

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, DashboardSeeder::class]);
    Filament::setCurrentPanel('dashboard');
    Notification::fake();

    $this->digital = Department::query()->where('slug', Department::DIGITAL)->value('id');
    $this->head = dashboardUser(DashboardRole::DigitalHead);
    $this->creator = dashboardUser(DashboardRole::Creator);
    $this->production = Production::create([
        'department_id' => $this->digital, 'title' => 'Wawancara band kampus', 'pic_id' => $this->creator->id,
        'drive_url' => 'https://drive.google.com/drive/folders/produksi',
    ]);
});

it('creates a production and opens it to list its versions', function () {
    $this->actingAs($this->head);

    Livewire::test(CreateProduction::class)
        ->fillForm(['title' => 'Liputan OZ Fest', 'scheduled_at' => '2026-12-20 10:00'])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(ProductionResource::getUrl('edit', ['record' => Production::query()->latest('id')->first()]));
});

it('adds a version from the production, starting from its title and people but not its archive folder', function () {
    $this->actingAs($this->head);

    Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $this->production, 'pageClass' => EditProduction::class])
        ->callAction(TestAction::make('create')->table(), [
            'title' => 'Wawancara band kampus — potongan vertikal',
            'pillar' => 'music',
            'format' => 'Video vertikal 30–60 detik',
            'media_type' => 'video',
            'platforms' => [ContentPlatform::TikTok->value],
            'approver_id' => $this->head->id,
            'deadline' => '2026-12-22 17:00',
        ])
        ->assertHasNoFormErrors();

    $version = $this->production->versions()->sole();
    expect($version)
        ->pic_id->toBe($this->creator->id)          // the production's PIC
        ->department_id->toBe($this->digital)
        ->drive_url->toBeNull()                      // each version needs its own final file
        ->stage->toBe(ContentStage::Planning);
});

it('links an existing item as a version and unlinks it again', function () {
    $item = ContentItem::factory()->create(['title' => 'Foto carousel band']);
    $this->actingAs($this->head);
    $manager = fn () => Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $this->production, 'pageClass' => EditProduction::class]);

    $manager()->callAction(TestAction::make('associate')->table(), ['recordId' => $item->id]);
    expect($item->fresh()->production_id)->toBe($this->production->id);

    $manager()->callAction(TestAction::make('dissociate')->table($item));
    expect($item->fresh()->production_id)->toBeNull();
});

it('keeps the versions when a production is deleted', function () {
    $item = ContentItem::factory()->create(['production_id' => $this->production->id]);

    $this->production->delete();

    expect($item->fresh())->not->toBeNull()->production_id->toBeNull();
});

it('shows a creator only the productions and versions they work on', function () {
    $other = Production::create(['department_id' => $this->digital, 'title' => 'Produksi lain']);
    $mine = ContentItem::factory()->create(['title' => 'Versi saya', 'production_id' => $other->id, 'pic_id' => $this->creator->id]);
    $theirs = ContentItem::factory()->create(['title' => 'Versi orang lain', 'production_id' => $other->id, 'pic_id' => $this->head->id]);
    $hidden = Production::create(['department_id' => $this->digital, 'title' => 'Tidak terlihat']);
    $this->actingAs($this->creator);

    expect(Production::query()->visibleTo($this->creator)->pluck('title')->sort()->values()->all())
        ->toBe(['Produksi lain', 'Wawancara band kampus']);
    $this->get(ProductionResource::getUrl('edit', ['record' => $hidden]))->assertNotFound();
    $this->get(ProductionResource::getUrl('create'))->assertForbidden();

    Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $other, 'pageClass' => EditProduction::class])
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs])
        ->assertActionHidden(TestAction::make('create')->table())
        ->assertActionHidden(TestAction::make('associate')->table());
});

it('reports the average number of versions made per production in the month', function () {
    $this->actingAs($this->head);
    $this->travelTo(CarbonImmutable::parse('2026-11-03 09:00', 'Asia/Jakarta'));
    $this->production->update(['scheduled_at' => '2026-11-02 10:00']);
    $second = Production::create(['department_id' => $this->digital, 'title' => 'Liputan event', 'scheduled_at' => '2026-11-10 10:00']);
    Production::create(['department_id' => $this->digital, 'title' => 'Desember', 'scheduled_at' => '2026-12-01 10:00']);

    $made = fn (Production $production) => tap(ContentItem::factory()->create([
        'production_id' => $production->id, 'drive_url' => 'https://drive.google.com/x', 'approver_id' => $this->head->id,
    ]), fn (ContentItem $item) => toApproval($item));
    collect(range(1, 4))->each(fn () => $made($this->production));
    $made($second);
    ContentItem::factory()->create(['production_id' => $second->id]); // only planned: not made yet

    expect(MonthlyReportFigures::for($this->digital, CarbonImmutable::parse('2026-11-01'))['versions_per_production'])
        ->toBe(['productions' => 2, 'versions' => 5, 'average' => 2.5]);
});
