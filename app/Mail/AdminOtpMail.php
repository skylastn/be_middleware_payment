<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $code,
        public int $ttlMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your backoffice login code',
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: '<p>Your backoffice login code is:</p>'
                .'<p style="font-size:24px;letter-spacing:4px;font-weight:bold">'.e($this->code).'</p>'
                .'<p>This code expires in '.$this->ttlMinutes.' minutes. If you did not request it, ignore this email.</p>',
        );
    }
}
