<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Internal digest of overdue and due-soon T&A milestones. Order numbers only: no customer data. */
class TaDigestMail extends Mailable
{
    /** @param  array<int, array{order:string,name:string,planned:string,late:int}>  $items */
    public function __construct(public readonly string $name, public readonly array $items)
    {
    }

    public function envelope(): Envelope
    {
        $late = collect($this->items)->where('late', '>', 0)->count();

        return new Envelope(subject: '[BuyingCore] T&A: '.($late > 0 ? $late.' overdue, ' : '').count($this->items).' milestone(s) need attention');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.ta-digest');
    }
}
