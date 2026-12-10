<?php

namespace App\Jobs;

use App\Mail\AdminOtpMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendAdminOtpMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(
        public string $email,
        public string $code,
        public int $ttlMinutes,
    ) {}

    public function handle(): void
    {
        Mail::to($this->email)->send(new AdminOtpMail($this->code, $this->ttlMinutes));
    }
}
