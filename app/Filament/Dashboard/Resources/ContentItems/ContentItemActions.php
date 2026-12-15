<?php

namespace App\Filament\Dashboard\Resources\ContentItems;

use App\Enums\ContentStage;
use App\Models\ContentItem;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Lolos QC, Minta Perbaikan, Setujui, Minta Revisi and Pindah Tahap, shared by the table, the edit page and the board.
 * The rules themselves are in ContentItem and ContentItemPolicy.
 */
class ContentItemActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [self::passQc(), self::requestQcFix(), self::approve(), self::requestRevision(), self::publishCheck(), self::move()];
    }

    public static function passQc(): Action
    {
        return Action::make('passQc')
            ->label('Lolos QC')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (ContentItem $record): bool => auth()->user()->can('qc', $record))
            ->modalHeading(fn (ContentItem $record): string => 'Lolos QC: '.$record->title)
            ->modalDescription('Isi, akurasi, caption, format, dan kategori konten sudah diperiksa. Konten akan diajukan ke approver.')
            ->schema([
                Textarea::make('note')->label('Catatan (opsional)')->rows(2),
            ])
            ->action(self::guarded(function (ContentItem $record, array $data): void {
                $record->passQc(auth()->user(), $data['note'] ?? null);
                Notification::make()->success()->title('Lolos QC, approver sudah diberi tahu')->send();
            }));
    }

    public static function requestQcFix(): Action
    {
        return Action::make('requestQcFix')
            ->label('Minta Perbaikan')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->visible(fn (ContentItem $record): bool => auth()->user()->can('qc', $record))
            ->modalHeading(fn (ContentItem $record): string => 'Minta perbaikan: '.$record->title)
            ->schema([
                Textarea::make('note')->label('Apa yang perlu diperbaiki?')->rows(3)->required(),
            ])
            ->action(self::guarded(function (ContentItem $record, array $data): void {
                $record->requestQcFix(auth()->user(), $data['note']);
                Notification::make()->success()->title('Perbaikan diminta, PIC sudah diberi tahu')->send();
            }));
    }

    /** Cek sebelum publikasi (SOP Tim Digital Bab 6-1): every point, ticked by the PIC or a Strategist/Head. */
    public static function publishCheck(): Action
    {
        return Action::make('publishCheck')
            ->label('Cek sebelum publikasi')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->color('primary')
            ->visible(fn (ContentItem $record): bool => $record->publish_checked_at === null && auth()->user()->can('checkPublish', $record))
            ->modalHeading(fn (ContentItem $record): string => 'Cek sebelum publikasi: '.$record->title)
            ->modalDescription('SOP Bab 6-1. Persetujuan sudah dipastikan sistem; centang semua poin lain setelah benar-benar dicek.')
            ->schema(fn (ContentItem $record): array => [
                CheckboxList::make('checks')
                    ->label('Sudah dipastikan')
                    ->options($record->publishChecklist())
                    ->required()
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        if (count(array_intersect((array) $value, array_keys($record->publishChecklist()))) < count($record->publishChecklist())) {
                            $fail('Semua poin wajib dicentang sebelum publikasi.');
                        }
                    }),
            ])
            ->action(self::guarded(function (ContentItem $record): void {
                $record->confirmPublishCheck(auth()->user());
                Notification::make()->success()->title('Cek sebelum publikasi tercatat')->send();
            }));
    }

    public static function approve(): Action
    {
        return Action::make('approve')
            ->label('Setujui')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (ContentItem $record): bool => auth()->user()->can('approve', $record))
            ->modalHeading(fn (ContentItem $record): string => 'Setujui: '.$record->title)
            ->modalDescription('Konten akan pindah ke Publishing.')
            ->schema([
                Textarea::make('note')->label('Catatan (opsional)')->rows(2),
            ])
            ->action(self::guarded(function (ContentItem $record, array $data): void {
                $record->approve(auth()->user(), $data['note'] ?? null);
                Notification::make()->success()->title('Konten disetujui')->send();
            }));
    }

    public static function requestRevision(): Action
    {
        return Action::make('requestRevision')
            ->label('Minta Revisi')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->visible(fn (ContentItem $record): bool => auth()->user()->can('approve', $record))
            ->modalHeading(fn (ContentItem $record): string => 'Minta revisi: '.$record->title)
            ->schema([
                Textarea::make('note')->label('Apa yang perlu direvisi?')->rows(3)->required(),
            ])
            ->action(self::guarded(function (ContentItem $record, array $data): void {
                $record->requestRevision(auth()->user(), $data['note']);
                Notification::make()->success()->title('Revisi diminta, PIC sudah diberi tahu')->send();
            }));
    }

    public static function move(): Action
    {
        return Action::make('move')
            ->label('Pindah tahap')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->visible(fn (ContentItem $record): bool => self::stageOptions($record) !== [])
            ->schema(fn (ContentItem $record): array => [
                Select::make('stage')->label('Ke tahap')->options(self::stageOptions($record))->required(),
                Textarea::make('note')->label('Catatan (opsional)')->rows(2),
            ])
            ->action(self::guarded(function (ContentItem $record, array $data): void {
                self::moveTo($record, ContentStage::from($data['stage']), $data['note'] ?? null);
                Notification::make()->success()->title('Tahap diperbarui')->send();
            }));
    }

    /** Checks the policy, then moves; the model may still refuse (no approval, no Drive link). */
    public static function moveTo(ContentItem $record, ContentStage $stage, ?string $note = null): void
    {
        Gate::authorize('move', [$record, $stage]);

        $record->moveTo($stage, $note);

        if ($stage === ContentStage::Brief && ($warning = $record->briefLeadWarning())) {
            Notification::make()->warning()->title('Brief mepet')->body($warning)->persistent()->send();
        }
    }

    /**
     * Stages this user may move the item to. Approval only from Quality Control, Publishing only through Setujui.
     *
     * @return array<string, string>
     */
    public static function stageOptions(ContentItem $record): array
    {
        return collect(ContentStage::cases())
            ->reject(fn (ContentStage $stage): bool => $stage === $record->stage
                || ($stage->needsApproval() && ! $record->stage->needsApproval())
                || ($stage === ContentStage::Approval && $record->stage !== ContentStage::Qc)
                || ! auth()->user()->can('move', [$record, $stage]))
            ->mapWithKeys(fn (ContentStage $stage): array => [$stage->value => $stage->getLabel()])
            ->all();
    }

    /** Shows a rule the model refused (ValidationException) as a notification instead of a silent error. */
    private static function guarded(Closure $callback): Closure
    {
        return function (ContentItem $record, array $data, Action $action, Component $livewire) use ($callback): void {
            try {
                $callback($record, $data);
                $livewire->dispatch('stage-changed');
            } catch (ValidationException $e) {
                Notification::make()->danger()->title($e->validator->errors()->first())->send();
                $action->halt();
            }
        };
    }
}
