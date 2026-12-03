<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class VerifyEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Verify your email for Case Book',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.message',
            text: 'mail.message-text',
            with: [
                'heading' => 'Verify your email',
                'paragraphs' => [
                    'Use this link to confirm '.$this->user->email.' and open your Case Book dashboard. The link expires in 24 hours.',
                ],
                'highlight' => null,
                'actionLabel' => 'Verify email',
                'actionUrl' => $this->verificationUrl(),
            ],
        );
    }

    public function verificationUrl(): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addDay(),
            [
                'id' => $this->user->getKey(),
                'hash' => sha1($this->user->getEmailForVerification()),
            ],
        );
    }
}
