<?php

namespace App\Mail;

use App\Models\SatisfactionSurvey;
use App\Models\Worksheet;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SatisfactionSurveyInvitation extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        protected SatisfactionSurvey $survey,
        protected Worksheet $worksheet,
    ) {
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Kérjük, értékelje munkánkat – ' . $this->survey->title,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.satisfaction-survey-invitation',
            with: [
                'survey' => $this->survey,
                'worksheet' => $this->worksheet,
                'surveyUrl' => route('satisfaction-surveys.show', $this->survey) . '?worksheet_id=' . $this->worksheet->id,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
