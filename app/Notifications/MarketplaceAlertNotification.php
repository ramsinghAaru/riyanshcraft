<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MarketplaceAlertNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $title,
        public string $message,
        public string $category = 'general',
        public array $meta = []
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("RIYANSH LIVING — {$this->title}")
            ->view('emails.riyansh_alert', [
                'recipientName' => $notifiable->name ?? 'Valued Partner',
                'title' => $this->title,
                'messageBody' => $this->message,
                'category' => $this->category,
                'meta' => $this->meta,
            ]);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'category' => $this->category,
            'meta' => $this->meta,
        ];
    }
}
