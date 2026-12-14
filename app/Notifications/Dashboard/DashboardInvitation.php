<?php

namespace App\Notifications\Dashboard;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * Invite-only accounts: the set-password link for a new dashboard user, on the
 * dashboard panel's own reset page (the `dashboard` broker: valid 48 hours).
 */
class DashboardInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public string $token)
    {
        $this->onQueue(config('oz.queues.mail'));
        $this->locale('id'); // the dashboard is Indonesian-only; the queue worker runs in English
    }

    public static function sendTo(User $user): void
    {
        $user->notify(new self(Password::broker('dashboard')->createToken($user)));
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
        return (new MailMessage)
            ->subject('Undangan OZ Dashboard')
            ->greeting("Halo {$notifiable->name},")
            ->line('Anda diundang ke OZ Dashboard, dashboard kerja internal OZ Media.')
            ->line('Buat password Anda lewat tombol di bawah. Link ini berlaku 48 jam; setelah itu, pakai "Lupa password" di halaman login.')
            ->action('Buat password', Filament::getPanel('dashboard')->getResetPasswordUrl($this->token, $notifiable))
            ->salutation('OZ Dashboard');
    }
}
