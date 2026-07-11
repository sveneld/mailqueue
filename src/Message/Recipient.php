<?php

declare(strict_types=1);

namespace MailQueue\Message;

readonly class Recipient
{
    public string $email;
    public string $name;

    public function __construct(
        string $email,
        string $name = '',
    ) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException(sprintf('Invalid email address: %s', $email));
        }

        $this->email = $email;
        $this->name = $name;
    }
}
