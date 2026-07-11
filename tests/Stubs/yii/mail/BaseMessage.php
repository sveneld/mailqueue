<?php

declare(strict_types=1);

namespace yii\mail;

use yii\base\BaseObject;

abstract class BaseMessage extends BaseObject implements MessageInterface
{
    public ?MailerInterface $mailer = null;

    public function send(?MailerInterface $mailer = null)
    {
        $mailer ??= $this->mailer;

        if ($mailer === null) {
            throw new \RuntimeException('No mailer available in test stub.');
        }

        return $mailer->send($this);
    }
}
