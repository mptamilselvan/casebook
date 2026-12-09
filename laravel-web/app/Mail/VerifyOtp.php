<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VerifyOtp extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $otp,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your Case Book verification code',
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
                    'Enter this one-time code to verify '.$this->user->email.' and open Case Book. The code expires in 15 minutes.',
                ],
                'highlight' => $this->otp,
                'actionLabel' => null,
                'actionUrl' => null,
            ],
        );
    }
}
