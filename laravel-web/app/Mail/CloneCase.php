<?php

namespace App\Mail;

use App\Models\CaseCloneInvite;
use App\Models\CourtCase;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class CloneCase extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public CourtCase $case,
        public User $requester,
        public CaseCloneInvite $invite,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Case clone approval requested',
        );
    }

    public function approveUrl(): string
    {
        return URL::temporarySignedRoute(
            'cases.approveClone',
            now()->addDays(7),
            [
                'invite' => $this->invite->id,
            ],
        );
    }

    public function content(): Content
    {
        $requesterName = trim((string) $this->requester->name);
        $who = $requesterName !== '' ? $requesterName : $this->requester->email;

        return new Content(
            view: 'mail.message',
            text: 'mail.message-text',
            with: [
                'heading' => 'Case clone approval requested',
                'paragraphs' => [
                    $who.' asked to clone your case into their office.',
                    'Approve to copy the case name, details, and documents.',
                ],
                'highlight' => $this->case->case_unique_id,
                'actionLabel' => 'Approve clone',
                'actionUrl' => $this->approveUrl(),
            ],
        );
    }
}
