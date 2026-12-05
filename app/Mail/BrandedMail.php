<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * One branded template for every email the system sends.
 *
 * tone: info | success | warning | danger (drives the accent colour of the card).
 * details: ['Label' => 'Value'] rendered as a tidy key/value table.
 * code: a short one-time code shown in a large block (OTP emails).
 * files: [['path' => '/abs/file.pdf', 'as' => 'name.pdf', 'mime' => 'application/pdf']]
 */
class BrandedMail extends Mailable
{
    public function __construct(
        public string $mailSubject,
        public string $heading,
        public array $paragraphs = [],
        public array $details = [],
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
        public ?string $greeting = null,
        public ?string $footnote = null,
        public string $tone = 'info',
        public ?string $preheader = null,
        public ?string $code = null,
        public array $files = [],
        public ?array $replyToAddress = null,
    ) {
    }

    public function envelope(): Envelope
    {
        $replyTo = [];

        if (! empty($this->replyToAddress['email'])) {
            $replyTo[] = new Address($this->replyToAddress['email'], $this->replyToAddress['name'] ?? null);
        }

        return new Envelope(subject: $this->mailSubject, replyTo: $replyTo);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.branded');
    }

    public function attachments(): array
    {
        return collect($this->files)
            ->filter(fn ($f) => ! empty($f['path']) && is_file($f['path']))
            ->map(function ($f) {
                $attachment = Attachment::fromPath($f['path']);

                if (! empty($f['as'])) {
                    $attachment = $attachment->as($f['as']);
                }

                if (! empty($f['mime'])) {
                    $attachment = $attachment->withMime($f['mime']);
                }

                return $attachment;
            })
            ->all();
    }
}
