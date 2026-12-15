<?php

namespace App\Notifications\Dashboard;

use App\Filament\Dashboard\Resources\ContentItems\ContentItemResource;
use App\Models\ContentItem;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * The team dashboard's workflow emails, sent from the `mail` queue.
 */
class ContentItemNotification extends Notification implements ShouldQueue
{
    use Queueable, SerializesModels;

    public const ASSIGNED = 'assigned';

    public const APPROVAL = 'approval';

    public const REVISION = 'revision';

    public const QC = 'qc';

    public const QC_FIX = 'qc_fix';

    public const DEADLINE = 'deadline';

    /** The item was deleted before the email went out: drop it rather than fail. */
    public bool $deleteWhenMissingModels = true;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public ContentItem $item, public string $kind, public ?string $note = null)
    {
        $this->onQueue(config('oz.queues.mail'));
        $this->locale('id'); // the dashboard is Indonesian-only; the queue worker runs in English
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
        [$subject, $line] = match ($this->kind) {
            self::ASSIGNED => ['Tugas baru', 'Anda ditunjuk sebagai PIC untuk konten ini.'],
            self::APPROVAL => ['Perlu persetujuan', 'Konten ini menunggu persetujuan Anda.'],
            self::REVISION => ['Revisi diminta', 'Konten Anda perlu direvisi.'],
            self::QC => ['Perlu QC', 'Konten ini menunggu pemeriksaan Quality Control: isi, akurasi, caption, format, dan kategori konten.'],
            self::QC_FIX => ['Perbaikan dari QC', 'Konten Anda perlu diperbaiki sebelum diajukan ke Approval.'],
            self::DEADLINE => ['Deadline besok', 'Deadline konten ini besok, '.$this->item->deadline->translatedFormat('l, d M Y H:i').' WIB.'],
        };

        return (new MailMessage)
            ->subject("{$subject}: {$this->item->title}")
            ->greeting("Halo {$notifiable->name},")
            ->line($line)
            ->line("**{$this->item->title}** ({$this->item->stage->getLabel()})")
            ->when($this->note, fn (MailMessage $mail) => $mail->line('Catatan: '.$this->note))
            ->action('Buka konten', ContentItemResource::getUrl('edit', ['record' => $this->item], panel: 'dashboard'))
            ->salutation('OZ Dashboard');
    }
}
