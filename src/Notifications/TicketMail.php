<?php

declare(strict_types=1);

namespace Simplify\Hosting\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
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
            ->line(new HtmlString(self::literal(Str::limit($this->text, 1000))))
            ->action(__('simplify-hosting::tickets.open'), $this->url);
    }

    /**
     * The text as it was typed, for a line of the email. Laravel reads a line as Markdown: "[text](address)" would be
     * a link and "![](address)" a picture from another site, in the email support opens. Everything but letters,
     * digits and spaces is written as a character reference, which shows as itself in the HTML part and in the
     * plain-text part. One paragraph, as Laravel makes of a line.
     */
    public static function literal(string $text): string
    {
        $line = trim(implode(' ', array_map('trim', preg_split('/\r\n|\r|\n/', mb_scrub($text)) ?: [])));

        return (string) preg_replace_callback('/[^\p{L}\p{N} ]/u', fn (array $match): string => '&#'.mb_ord($match[0]).';', $line);
    }
}
