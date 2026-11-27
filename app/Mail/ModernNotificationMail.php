<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ModernNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $emailTitle;
    public string $bodyText;
    public array $details;
    public ?string $actionUrl;
    public ?string $actionText;

    /**
     * Create a new message instance.
     */
    public function __construct(
        string $title,
        string $bodyText,
        array $details = [],
        ?string $actionUrl = null,
        ?string $actionText = null
    ) {
        $this->emailTitle = $title;
        $this->bodyText = $bodyText;
        $this->details = $details;
        $this->actionUrl = $actionUrl;
        $this->actionText = $actionText;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->emailTitle,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.modern_notification',
            with: [
                'title' => $this->emailTitle,
                'bodyText' => $this->bodyText,
                'details' => $this->details,
                'actionUrl' => $this->actionUrl,
                'actionText' => $this->actionText,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        return [];
    }
}
