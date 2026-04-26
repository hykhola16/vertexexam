<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AdminOutboundMessageMail extends Mailable
{
    public function __construct(
        public array $branding,
        public string $subjectLine,
        public string $bodyText,
        public ?string $replyToAddress = null,
        public ?string $replyToName = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->subjectLine,
            replyTo: $this->replyToAddress
                ? [new Address($this->replyToAddress, $this->replyToName)]
                : [],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.admin-outbound-message',
        );
    }
}
