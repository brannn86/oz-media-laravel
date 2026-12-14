<?php

namespace App\Filament\Dashboard\Resources\MonthlyReports;

use App\Models\MonthlyReport;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * Cetak, Ajukan, Setujui and Kembalikan. The rules are in MonthlyReport and its policy.
 */
class MonthlyReportActions
{
    /**
     * @return list<Action>
     */
    public static function all(): array
    {
        return [self::print(), self::submit(), self::approve(), self::returnForRevision()];
    }

    public static function print(): Action
    {
        return Action::make('print')
            ->label('Cetak / PDF')
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->url(fn (MonthlyReport $record): string => route('filament.dashboard.monthly-reports.print', $record), shouldOpenInNewTab: true);
    }

    public static function submit(): Action
    {
        return Action::make('submit')
            ->label('Ajukan ke management')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->visible(fn (MonthlyReport $record): bool => auth()->user()->can('submit', $record))
            ->requiresConfirmation()
            ->modalDescription('Angka laporan dibekukan dan management diberi tahu. Laporan tidak bisa diubah lagi kecuali dikembalikan.')
            ->action(function (MonthlyReport $record, Action $action, Component $livewire): void {
                // Submit what is on screen, not what was saved last.
                if ($livewire instanceof EditRecord) {
                    $livewire->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    $record->refresh();
                }

                try {
                    $record->submit(auth()->user());
                } catch (ValidationException $e) {
                    Notification::make()->danger()->title($e->validator->errors()->first())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Laporan diajukan')->send();
                $livewire->redirect(MonthlyReportResource::getUrl('view', ['record' => $record]));
            });
    }

    public static function approve(): Action
    {
        return Action::make('approve')
            ->label('Setujui')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->visible(fn (MonthlyReport $record): bool => auth()->user()->can('approve', $record))
            ->requiresConfirmation()
            ->action(function (MonthlyReport $record, Component $livewire): void {
                $record->approve(auth()->user());
                Notification::make()->success()->title('Laporan disetujui')->send();
                $livewire->redirect(MonthlyReportResource::getUrl('view', ['record' => $record]));
            });
    }

    public static function returnForRevision(): Action
    {
        return Action::make('returnForRevision')
            ->label('Kembalikan')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->visible(fn (MonthlyReport $record): bool => auth()->user()->can('approve', $record))
            ->schema([
                Textarea::make('note')->label('Apa yang perlu diperbaiki?')->rows(3)->required(),
            ])
            ->action(function (MonthlyReport $record, array $data, Component $livewire): void {
                $record->returnForRevision(auth()->user(), $data['note']);
                Notification::make()->success()->title('Laporan dikembalikan ke draf')->send();
                $livewire->redirect(MonthlyReportResource::getUrl('view', ['record' => $record]));
            });
    }
}
