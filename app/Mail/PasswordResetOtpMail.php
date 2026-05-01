<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordResetOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        protected array $branding,
        protected string $otp,
        protected string $recipientName,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: data_get($this->branding, 'website_name', config('app.name', 'Vertex Exam')).' Password Reset OTP',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.password-reset-otp',
            with: [
                'branding' => $this->branding,
                'otp' => $this->otp,
                'recipientName' => $this->recipientName,
            ],
        );
    }
}
