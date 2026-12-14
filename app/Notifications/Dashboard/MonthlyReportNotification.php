<?php

namespace App\Notifications\Dashboard;

use App\Filament\Dashboard\Resources\MonthlyReports\MonthlyReportResource;
use App\Models\MonthlyReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Monthly report emails: submitted (to management), approved or returned (to whoever submitted it).
 */
class MonthlyReportNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const RETURNED = 'returned';

    public bool $deleteWhenMissingModels = true;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public MonthlyReport $report, public string $kind, public ?string $note = null)
    {
        $this->onQueue(config('oz.queues.mail'));
        $this->locale('id');
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = "Laporan {$this->report->department->name} {$this->report->monthLabel()}";

        [$subject, $line] = match ($this->kind) {
            self::SUBMITTED => ["Laporan bulanan diajukan: {$name}", 'Laporan ini menunggu persetujuan Anda.'],
            self::APPROVED => ["Laporan bulanan disetujui: {$name}", 'Laporan Anda sudah disetujui management.'],
            self::RETURNED => ["Laporan bulanan dikembalikan: {$name}", 'Management mengembalikan laporan ini untuk diperbaiki.'],
        };

        return (new MailMessage)
            ->subject($subject)
            ->greeting("Halo {$notifiable->name},")
            ->line($line)
            ->when($this->note, fn (MailMessage $mail) => $mail->line('Catatan: '.$this->note))
            ->action('Buka laporan', MonthlyReportResource::getUrl('edit', ['record' => $this->report], panel: 'dashboard'))
            ->salutation('OZ Dashboard');
    }
}
