<?php

declare(strict_types=1);

namespace Simplify\Hosting\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use Simplify\Hosting\Models\Ticket;

/** An email about a ticket: a new ticket or reply for support, an answer for the customer. Never an internal note. */
final class TicketMail extends Notification
{
    public function __construct(public readonly Ticket $ticket, public readonly string $headline, public readonly string $text, public readonly string $url) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('[Ticket #'.$this->ticket->id.'] '.$this->ticket->subject)
            ->line($this->headline)
            ->line(Str::limit($this->text, 1000))
            ->action(__('simplify-hosting::tickets.open'), $this->url);
    }
}
