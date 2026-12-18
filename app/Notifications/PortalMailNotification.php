<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PortalMailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array{title: string, body: string, url: string, category?: string} $payload */
    public function __construct(public array $payload)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = (string) ($this->payload['url'] ?? '/');
        $actionLabel = match (true) {
            str_starts_with($url, '/penyewa/pembayaran') => 'Lihat & Bayar Tagihan',
            str_starts_with($url, '/pemilik/pembayaran') => 'Buka Pembayaran Pemilik',
            default => 'Buka RumahIjo',
        };

        return (new MailMessage)
            ->subject($this->payload['title'].' · RumahIjo')
            ->greeting('Halo, '.$notifiable->name)
            ->line($this->payload['body'])
            ->action($actionLabel, url($url))
            ->salutation('Salam hangat, RumahIjo');
    }
}
