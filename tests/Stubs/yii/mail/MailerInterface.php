<?php

declare(strict_types=1);

namespace yii\mail;

interface MailerInterface
{
    public function compose($view = null, array $params = []);

    public function send($message);

    /**
     * @param array<int, MessageInterface> $messages
     */
    public function sendMultiple(array $messages);
}
