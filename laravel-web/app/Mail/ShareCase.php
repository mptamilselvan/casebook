<?php

namespace App\Mail;

use App\Models\CourtCase;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ShareCase extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public CourtCase $case) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'A case was shared with you',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.message',
            text: 'mail.message-text',
            with: [
                'heading' => 'A case was shared with you',
                'paragraphs' => [
                    'Use this case id to find the shared case.',
                ],
                'highlight' => $this->case->case_unique_id,
                'actionLabel' => null,
                'actionUrl' => null,
            ],
        );
    }
}
