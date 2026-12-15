<?php

namespace App\Notifications\Dashboard;

use App\Filament\Dashboard\Resources\MonthlyReports\MonthlyReportResource;
use Filament\Pages\Dashboard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminders for the SOP's reporting rhythm (SOP Tim Digital Bab 4): the Weekly Performance Report
 * on Monday, and the Monthly Digital Performance Report by the 5th working day of the next month.
 */
class ReportReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const WEEKLY = 'weekly';

    public const MONTH_START = 'month_start';

    public const MONTH_DUE = 'month_due';

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $data  weekly: lines (list<string>); monthly: month (label), due (label)
     */
    public function __construct(public string $kind, public array $data)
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
        $mail = (new MailMessage)->greeting("Halo {$notifiable->name},")->salutation('OZ Dashboard');

        return match ($this->kind) {
            self::WEEKLY => $mail
                ->subject('Weekly Performance Report: '.$this->data['week'])
                ->line('Hari ini Senin: waktunya Weekly Performance Report dan evaluasi mingguan (SOP Tim Digital Bab 10-2). Ringkasan minggu lalu dari dashboard:')
                ->lines(array_map(fn (string $line): string => '- '.$line, $this->data['lines']))
                ->line('Bahas juga: konten terbaik dan terendah, pertumbuhan audiens, respons komunitas, kendala, dan rencana minggu ini.')
                ->action('Buka dashboard', Dashboard::getUrl(panel: 'dashboard')),
            self::MONTH_START => $mail
                ->subject('Laporan bulanan '.$this->data['month'].' dimulai')
                ->line('Bulan '.$this->data['month'].' sudah selesai. Isi Metrik Platform bulan itu dari insight resmi tiap platform, lalu susun laporannya.')
                ->line('Batas pengajuan: '.$this->data['due'].' (hari kerja ke-5).')
                ->action('Buka Laporan Bulanan', MonthlyReportResource::getUrl(panel: 'dashboard')),
            self::MONTH_DUE => $mail
                ->subject('Hari ini batas laporan bulanan '.$this->data['month'])
                ->line('Laporan bulanan '.$this->data['month'].' belum diajukan ke management. Batasnya hari ini, hari kerja ke-5.')
                ->action('Buka Laporan Bulanan', MonthlyReportResource::getUrl(panel: 'dashboard')),
        };
    }
}
