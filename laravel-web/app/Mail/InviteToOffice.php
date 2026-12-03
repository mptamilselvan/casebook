<?php

namespace App\Mail;

use App\Models\Office;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class InviteToOffice extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Office $office,
        public string $email,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Invitation to join '.$this->office->name,
        );
    }

    public function acceptUrl(): string
    {
        return URL::temporarySignedRoute(
            'offices.accept',
            now()->addDays(7),
            [
                'office' => $this->office->id,
                'email' => $this->email,
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.message',
            text: 'mail.message-text',
            with: [
                'heading' => 'Join '.$this->office->name,
                'paragraphs' => [
                    'Please accept this invitation to join my office.',
                    'Office: '.$this->office->name,
                ],
                'highlight' => null,
                'actionLabel' => 'Accept',
                'actionUrl' => $this->acceptUrl(),
            ],
        );
    }
}
