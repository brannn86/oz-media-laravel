<?php

namespace App\Filament\Dashboard\Widgets;

use App\Enums\ContentStage;
use App\Filament\Dashboard\Resources\ContentItems\ContentItemResource;
use App\Models\ContentItem;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Everything waiting in Approval, oldest first, with its SLA (SOP Bab 5-2):
 * rutin 4 working hours, komersial 1 working day; event and sensitive by urgency.
 */
class ApprovalQueue extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Menunggu persetujuan')
            ->description('Batas: konten rutin 4 jam kerja, komersial 1 hari kerja (Senin–Jumat 09.00–17.00 WIB).')
            ->query(fn () => ContentItem::query()
                ->visibleTo(auth()->user())
                ->where('stage', ContentStage::Approval)
                ->with(['pic', 'approver']))
            ->defaultSort('approval_requested_at')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->recordUrl(fn (ContentItem $record): string => ContentItemResource::getUrl('edit', ['record' => $record]))
            ->columns([
                TextColumn::make('title')->label('Judul')->wrap()->weight('medium'),
                TextColumn::make('content_type')->label('Jenis'),
                TextColumn::make('approver.name')->label('Approver'),
                TextColumn::make('approval_requested_at')->label('Masuk')->since(),
                TextColumn::make('sla')
                    ->label('Batas')
                    ->state(fn (ContentItem $record): string => $record->approvalDueAt()?->translatedFormat('D d M H:i') ?? 'Sesuai urgensi')
                    ->badge()
                    ->color(fn (ContentItem $record): string => match (true) {
                        $record->isApprovalOverdue() => 'danger',
                        $record->approvalDueAt() === null => 'gray',
                        default => 'success',
                    })
                    ->description(fn (ContentItem $record): ?string => $record->isApprovalOverdue() ? 'Lewat SLA' : null),
            ])
            ->emptyStateHeading('Tidak ada yang menunggu persetujuan');
    }
}
