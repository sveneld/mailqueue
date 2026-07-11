<?php

declare(strict_types=1);

namespace MailQueue\Processing;

class ProcessingReport
{
    public function __construct(
        private int $processed = 0,
        private int $sent = 0,
        private int $released = 0,
    ) {
    }

    public function incrementProcessed(): void
    {
        $this->processed++;
    }

    public function incrementSent(): void
    {
        $this->sent++;
    }

    public function incrementReleased(): void
    {
        $this->released++;
    }

    public function processed(): int
    {
        return $this->processed;
    }

    public function sent(): int
    {
        return $this->sent;
    }

    public function released(): int
    {
        return $this->released;
    }
}
