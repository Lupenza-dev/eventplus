<?php

namespace App\Jobs;

use App\Concerns\GeminiAiTrait;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessWhatsappMessage implements ShouldQueue
{
    use GeminiAiTrait, Queueable;

    /**
     * Retrying could send the user duplicate replies, so run once.
     */
    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(
        public string $phoneNumber,
        public string $messageType,
        public ?string $body = null,
        public ?string $replyId = null,
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $this->handleIncomingMessage($this->phoneNumber, $this->messageType, $this->body, $this->replyId);
    }
}
