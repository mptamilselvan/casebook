<?php

namespace App\Mail;

use App\Models\CourtCase;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NextHearingReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public CourtCase $case,
        public string $whenLabel,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Hearing in '.$this->whenLabel.': '.$this->case->title,
        );
    }

    public function content(): Content
    {
        $date = $this->case->next_hearing?->toDateString() ?? 'the listed date';
        $paragraphs = [
            $this->case->title.' is listed for hearing on '.$date.'.',
        ];
        if (filled($this->case->parties_label)) {
            $paragraphs[] = 'Parties: '.$this->case->parties_label;
        }
        $paragraphs[] = 'Court: '.$this->case->court;

        return new Content(
            view: 'mail.message',
            text: 'mail.message-text',
            with: [
                'heading' => 'Hearing in '.$this->whenLabel,
                'paragraphs' => $paragraphs,
                'highlight' => null,
                'actionLabel' => null,
                'actionUrl' => null,
            ],
        );
    }
}
