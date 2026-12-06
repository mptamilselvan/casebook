<?php

namespace App\Mail;

use App\Models\CourtCase;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ShareCase extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public CourtCase $case,
        public string $email,
        public ?string $officeName = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->officeName
                ? 'A case was shared with your office'
                : 'A case was shared with you',
        );
    }

    public function approveUrl(): string
    {
        return URL::temporarySignedRoute(
            'cases.approve',
            now()->addDays(7),
            [
                'case' => $this->case->id,
                'email' => Str::lower(trim($this->email)),
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.message',
            text: 'mail.message-text',
            with: [
                'heading' => $this->officeName
                    ? 'A case was shared with '.$this->officeName
                    : 'A case was shared with you',
                'paragraphs' => array_values(array_filter([
                    $this->officeName
                        ? 'Approve to add this case to '.$this->officeName.'.'
                        : 'Use this case id to find the shared case.',
                    'Open the approve link to accept access to this case.',
                ])),
                'highlight' => $this->case->case_unique_id,
                'actionLabel' => 'Approve',
                'actionUrl' => $this->approveUrl(),
            ],
        );
    }
}
