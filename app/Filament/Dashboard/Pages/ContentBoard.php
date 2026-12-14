<?php

namespace App\Filament\Dashboard\Pages;

use App\Enums\ContentStage;
use App\Filament\Dashboard\Resources\ContentItems\ContentItemActions;
use App\Models\ContentItem;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * Kanban by stage. Dragging a card calls moveItem(), which goes through the same
 * policy and model rules as "Pindah tahap"; approving stays a button on the item.
 * Keyboard users: each card links to the item, where "Pindah tahap" does the same.
 */
class ContentBoard extends Page
{
    protected string $view = 'filament.dashboard.pages.content-board';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static ?string $navigationLabel = 'Papan Konten';

    protected static ?string $title = 'Papan Konten';

    protected static ?int $navigationSort = 0;

    /** Monitoring & Evaluasi shows only recent items, so the column doesn't grow forever. */
    public const EVALUATION_DAYS = 14;

    public bool $onlyMine = false;

    public static function canAccess(): bool
    {
        return auth()->user()->can('viewAny', ContentItem::class);
    }

    /**
     * @return Collection<string, Collection<int, ContentItem>>
     */
    #[Computed]
    public function columns(): Collection
    {
        return ContentItem::query()
            ->visibleTo(auth()->user())
            ->when($this->onlyMine, fn ($query) => $query->where('pic_id', auth()->id()))
            ->where(fn ($query) => $query
                ->where('stage', '!=', ContentStage::Evaluation)
                ->orWhere('updated_at', '>=', now()->subDays(self::EVALUATION_DAYS)))
            ->with('pic')
            ->orderBy('deadline')
            ->get()
            ->groupBy(fn (ContentItem $item): string => $item->stage->value);
    }

    public function moveItem(int $id, string $stage): void
    {
        $item = ContentItem::query()->visibleTo(auth()->user())->findOrFail($id);
        $to = ContentStage::from($stage);

        try {
            ContentItemActions::moveTo($item, $to);
            Notification::make()->success()->title("Dipindah ke {$to->getLabel()}")->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title($e->validator->errors()->first())->send();
        } catch (AuthorizationException) {
            Notification::make()->danger()->title("Anda tidak bisa memindahkan konten ini ke {$to->getLabel()}.")->send();
        }

        unset($this->columns);
    }
}
