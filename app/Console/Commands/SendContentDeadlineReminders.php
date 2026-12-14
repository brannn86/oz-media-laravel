<?php

namespace App\Console\Commands;

use App\Enums\ContentStage;
use App\Models\ContentItem;
use App\Notifications\Dashboard\ContentItemNotification;
use App\Support\WorkingHours;
use Illuminate\Console\Command;

class SendContentDeadlineReminders extends Command
{
    protected $signature = 'oz:content-deadlines';

    protected $description = 'Email each PIC whose team dashboard content is due tomorrow (WIB) and not yet published';

    public function handle(): int
    {
        $tomorrow = now(WorkingHours::TIMEZONE)->addDay();

        $items = ContentItem::query()
            ->whereBetween('deadline', [$tomorrow->copy()->startOfDay(), $tomorrow->copy()->endOfDay()])
            ->whereNotIn('stage', [ContentStage::Publishing->value, ContentStage::Evaluation->value])
            ->with('pic')
            ->get();

        $items->each(fn (ContentItem $item) => $item->pic->notify(new ContentItemNotification($item, ContentItemNotification::DEADLINE)));

        $this->components->info("Reminders queued: {$items->count()}.");

        return self::SUCCESS;
    }
}
