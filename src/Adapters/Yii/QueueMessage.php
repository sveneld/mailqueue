<?php

declare(strict_types=1);

namespace MailQueue\Adapters\Yii;

use MailQueue\Message\Attachment;
use MailQueue\Message\EmbeddedImage;
use yii\mail\BaseMessage;

class QueueMessage extends BaseMessage
{
    private string $charset = 'UTF-8';
    /**
     * @var string|array
     */
    private string|array $from = [];
    /**
     * @var string|array
     */
    private string|array $to = [];
    /**
     * @var string|array
     */
    private string|array $replyTo = [];
    /**
     * @var string|array
     */
    private string|array $cc = [];
    /**
     * @var string|array
     */
    private string|array $bcc = [];
    private string $subject = '';
    private string $textBody = '';
    private string $htmlBody = '';
    /**
     * @var list<Attachment>
     */
    private array $attachments = [];
    /**
     * @var list<EmbeddedImage>
     */
    private array $embeddedImages = [];

    public function getCharset()
    {
        return $this->charset;
    }

    public function setCharset($charset)
    {
        $this->charset = (string) $charset;

        return $this;
    }

    public function getFrom()
    {
        return $this->from;
    }

    public function setFrom($from)
    {
        $this->from = $this->normalizeAddressValue($from);

        return $this;
    }

    public function getTo()
    {
        return $this->to;
    }

    public function setTo($to)
    {
        $this->to = $this->normalizeAddressValue($to);

        return $this;
    }

    public function getReplyTo()
    {
        return $this->replyTo;
    }

    public function setReplyTo($replyTo)
    {
        $this->replyTo = $this->normalizeAddressValue($replyTo);

        return $this;
    }

    public function getCc()
    {
        return $this->cc;
    }

    public function setCc($cc)
    {
        $this->cc = $this->normalizeAddressValue($cc);

        return $this;
    }

    public function getBcc()
    {
        return $this->bcc;
    }

    public function setBcc($bcc)
    {
        $this->bcc = $this->normalizeAddressValue($bcc);

        return $this;
    }

    public function getSubject()
    {
        return $this->subject;
    }

    public function setSubject($subject)
    {
        $this->subject = (string) $subject;

        return $this;
    }

    public function setTextBody($text)
    {
        $this->textBody = (string) $text;

        return $this;
    }

    public function getTextBody(): string
    {
        return $this->textBody;
    }

    public function setHtmlBody($html)
    {
        $this->htmlBody = (string) $html;

        return $this;
    }

    public function getHtmlBody(): string
    {
        return $this->htmlBody;
    }

    public function attach($fileName, array $options = [])
    {
        $this->attachments[] = new Attachment((string) $fileName, isset($options['fileName']) ? (string) $options['fileName'] : null);

        return $this;
    }

    public function attachContent($content, array $options = [])
    {
        throw new \BadMethodCallException('QueueMessage does not support attachContent(); use attach() with a file path.');
    }

    public function embed($fileName, array $options = [])
    {
        $cid = isset($options['fileName']) ? (string) $options['fileName'] : basename((string) $fileName);
        $this->embeddedImages[] = new EmbeddedImage(
            (string) $fileName,
            $cid,
            isset($options['fileName']) ? (string) $options['fileName'] : null,
            'base64',
            isset($options['contentType']) ? (string) $options['contentType'] : null,
        );

        return 'cid:' . $cid;
    }

    public function embedContent($content, array $options = [])
    {
        throw new \BadMethodCallException('QueueMessage does not support embedContent(); use embed() with a file path.');
    }

    public function toString()
    {
        return (string) json_encode([
            'charset' => $this->charset,
            'from' => $this->from,
            'to' => $this->to,
            'replyTo' => $this->replyTo,
            'cc' => $this->cc,
            'bcc' => $this->bcc,
            'subject' => $this->subject,
            'textBody' => $this->textBody,
            'htmlBody' => $this->htmlBody,
            'attachments' => array_map(
                static fn (Attachment $attachment): array => [
                    'path' => $attachment->path,
                    'fileName' => $attachment->fileName,
                ],
                $this->attachments
            ),
            'embeddedImages' => array_map(
                static fn (EmbeddedImage $image): array => $image->toArray(),
                $this->embeddedImages
            ),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return $this->attachments;
    }

    /**
     * @return list<EmbeddedImage>
     */
    public function embeddedImages(): array
    {
        return $this->embeddedImages;
    }

    /**
     * @param string|array $value
     */
    private function normalizeAddressValue($value): string|array
    {
        if (is_string($value)) {
            return $value;
        }

        if (!is_array($value)) {
            return [];
        }

        return $value;
    }
}
