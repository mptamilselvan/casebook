<?php

namespace App\Mail;

use App\Models\Office;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class OfficeJoinRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Office $office,
        public User $requester,
        public User $admin,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Approve join request · '.$this->office->name,
        );
    }

    public function approveUrl(): string
    {
        return URL::temporarySignedRoute(
            'offices.approveJoin',
            now()->addDays(7),
            [
                'office' => $this->office->id,
                'user' => $this->requester->id,
                'email' => strtolower((string) $this->admin->email),
            ],
        );
    }

    public function content(): Content
    {
        $name = trim((string) $this->requester->name);
        if ($name === '') {
            $name = (string) $this->requester->email;
        }

        return new Content(
            view: 'mail.message',
            text: 'mail.message-text',
            with: [
                'heading' => 'Join request for '.$this->office->name,
                'paragraphs' => [
                    $name.' asked to join '.$this->office->name.'.',
                    'Approve to add them as an office member.',
                ],
                'highlight' => $this->office->office_unique_id,
                'actionLabel' => 'Approve',
                'actionUrl' => $this->approveUrl(),
            ],
        );
    }
}