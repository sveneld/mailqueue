<?php

declare(strict_types=1);

namespace yii\mail;

use yii\base\Component;

abstract class BaseMailer extends Component implements MailerInterface
{
    public $htmlLayout = 'layouts/html';
    public $textLayout = 'layouts/text';
    /**
     * @var array<string, mixed>
     */
    public array $messageConfig = [];
    public $messageClass = BaseMessage::class;

    public function compose($view = null, array $params = [])
    {
        $message = $this->createMessage();
        if ($view === null) {
            return $message;
        }

        if (is_array($view)) {
            if (isset($view['html'])) {
                $message->setHtmlBody('rendered:' . $view['html']);
            }
            if (isset($view['text'])) {
                $message->setTextBody('rendered:' . $view['text']);
            }
        } else {
            $message->setHtmlBody('rendered:' . $view);
            $message->setTextBody('rendered:' . $view);
        }

        return $message;
    }

    public function send($message)
    {
        return $this->sendMessage($message);
    }

    public function sendMultiple(array $messages)
    {
        $count = 0;
        foreach ($messages as $message) {
            if ($this->send($message)) {
                $count++;
            }
        }

        return $count;
    }

    protected function createMessage(): MessageInterface
    {
        $class = $this->messageConfig['class'] ?? $this->messageClass;
        $message = new $class();
        $message->mailer = $this;

        return $message;
    }

    abstract protected function sendMessage($message): bool;
}
