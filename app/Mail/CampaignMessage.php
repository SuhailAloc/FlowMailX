<?php

namespace App\Mail;

use App\Models\Delivery;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;

class CampaignMessage extends Mailable
{
    use Queueable;

    public function __construct(public Delivery $delivery) {}

    public function envelope(): Envelope
    {
        $contact = $this->delivery->contact;
        $workspace = $this->delivery->campaign->workspace;
        $unsubscribeUrl = URL::signedRoute('unsubscribe.process', ['contact' => $contact->id]);

        return new Envelope(
            from: new Address(
                $workspace->sender_email ?: config('mail.from.address'),
                $workspace->sender_name ?: $workspace->name,
            ),
            subject: $this->delivery->personalized_subject,
            using: [
                static function (Email $message) use ($unsubscribeUrl): void {
                    $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$unsubscribeUrl.'>');
                    $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                },
            ],
        );
    }

    public function content(): Content
    {
        $body = $this->delivery->personalized_body;

        return new Content(
            view: 'emails.campaign',
            text: 'emails.campaign-text',
            with: [
                'body' => $body,
                'textBody' => preg_replace('/\[\[inline-image-\d+\]\]/', '[Image included in email]', $body) ?? $body,
                'inlineImages' => $this->delivery->campaign->attachments->where('is_inline', true)->values(),
                'organizationName' => $this->delivery->campaign->workspace->name,
                'unsubscribeUrl' => URL::signedRoute('unsubscribe.confirm', ['contact' => $this->delivery->contact->id]),
            ],
        );
    }

    public function attachments(): array
    {
        return $this->delivery->campaign->attachments
            ->where('is_inline', false)
            ->map(fn ($attachment) => Attachment::fromStorageDisk('local', $attachment->disk_path)
                ->as($attachment->original_name)
                ->withMime($attachment->mime_type))
            ->all();
    }
}
