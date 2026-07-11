<?php

declare(strict_types=1);

namespace MailQueue\Routing;

readonly class TransportUsage
{
    public function __construct(
        public int $hourly = 0,
        public int $daily = 0,
        public int $monthly = 0,
    ) {
    }
}
