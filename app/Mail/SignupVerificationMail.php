<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SignupVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly string $verifyUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Confirm your email address'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.signup-verification',
            with: ['name' => $this->user->name, 'verifyUrl' => $this->verifyUrl],
        );
    }
}
