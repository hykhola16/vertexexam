<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class AdminSettingsTestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        protected array $branding,
        protected string $messageText,
        protected ?string $websiteLogoPath = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: data_get($this->branding, 'website_name', config('app.name', 'Vertex Exam')).' SMTP Test Mail',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.admin-settings-test',
            with: [
                'branding' => $this->branding,
                'messageText' => $this->messageText,
                'inlineLogoSrc' => $this->inlineLogoSrc(),
            ],
        );
    }

    protected function inlineLogoSrc(): ?string
    {
        if (! $this->websiteLogoPath) {
            return null;
        }

        try {
            $disk = Storage::disk('public');

            if (! $disk->exists($this->websiteLogoPath)) {
                return null;
            }

            $absolutePath = $disk->path($this->websiteLogoPath);
            $mimeType = mime_content_type($absolutePath) ?: 'image/png';
            $contents = file_get_contents($absolutePath);

            if ($contents === false) {
                return null;
            }

            return 'data:'.$mimeType.';base64,'.base64_encode($contents);
        } catch (\Throwable) {
            return null;
        }
    }
}
