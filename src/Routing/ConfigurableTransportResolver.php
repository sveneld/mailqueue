<?php

declare(strict_types=1);

namespace MailQueue\Routing;

use MailQueue\Contract\QueueStorageInterface;
use MailQueue\Contract\TransportResolverInterface;
use MailQueue\Message\EmailMessage;

class ConfigurableTransportResolver implements TransportResolverInterface
{
    /**
     * @param list<TransportRoute|array<string, mixed>> $routes
     */
    public function __construct(
        private readonly QueueStorageInterface $storage,
        private readonly array $routes,
    ) {
    }

    public function resolveCandidates(EmailMessage $message): array
    {
        $routes = array_map(
            static fn (TransportRoute|array $route): TransportRoute => $route instanceof TransportRoute ? $route : TransportRoute::fromConfig($route),
            $this->routes
        );

        usort(
            $routes,
            static function (TransportRoute $left, TransportRoute $right) use ($message): int {
                return $left->sortWeightFor($message) <=> $right->sortWeightFor($message);
            }
        );

        $resolved = [];
        $now = new \DateTimeImmutable();

        foreach ($routes as $route) {
            if (!$route->matchesMessage($message)) {
                continue;
            }

            if ($route->isExhausted($this->storage, $now)) {
                continue;
            }

            $resolved[] = $route->transportName;
        }

        return array_values(array_unique($resolved));
    }
}
