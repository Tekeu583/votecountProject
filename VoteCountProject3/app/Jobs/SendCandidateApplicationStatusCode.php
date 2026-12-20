<?php

namespace App\Jobs;

use App\Notifications\CandidateApplicationStatusCodeNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Notification;

class SendCandidateApplicationStatusCode implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly string $email,
        public readonly string $code,
    ) {}

    public function handle(): void
    {
        Notification::route('mail', $this->email)
            ->notify(new CandidateApplicationStatusCodeNotification($this->code));
    }
}
