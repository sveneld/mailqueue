<?php

declare(strict_types=1);

namespace MailQueue\Transport;

use MailQueue\Content\HtmlInlineImagePreparer;
use MailQueue\Contract\MailTransportInterface;
use MailQueue\Message\Attachment;
use MailQueue\Message\DeliveryResult;
use MailQueue\Message\EmailMessage;
use MailQueue\Message\EmbeddedImage;
use PHPMailer\PHPMailer\PHPMailer;

class PhpMailerTransport implements MailTransportInterface
{
    /**
     * @param array<string, mixed> $config
     * @param \Closure|null $configureMailer function (PHPMailer $mailer, EmailMessage $message, array $config): void
     */
    public function __construct(
        private readonly string $name,
        private readonly array $config,
        private readonly ?\Closure $configureMailer = null,
        private readonly ?HtmlInlineImagePreparer $htmlPreparer = null,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function send(EmailMessage $message): DeliveryResult
    {
        $log = [];
        $mailer = new PHPMailer(true);
        $mailer->CharSet = 'UTF-8';
        $mailer->Encoding = 'base64';
        $mailer->ContentType = 'text/html';
        $mailer->isHTML(true);
        $mailer->Timeout = (int) ($this->config['timeout'] ?? 300);
        $mailer->SMTPDebug = (int) ($this->config['debug'] ?? 0);
        $mailer->Debugoutput = static function (string $line, int $level) use (&$log): void {
            $log[] = sprintf('[%s] %s', $level, $line);
        };

        $this->configureTransport($mailer);

        $mailer->setFrom(
            (string) $this->config['from'],
            (string) ($this->config['fromName'] ?? '')
        );

        if (!empty($this->config['replyTo'])) {
            $mailer->addReplyTo((string) $this->config['replyTo']);
        }

        $mailer->addAddress($message->recipient->email, $message->recipient->name);
        foreach ($message->cc as $recipient) {
            $mailer->addCC($recipient->email, $recipient->name);
        }
        foreach ($message->bcc as $recipient) {
            $mailer->addBCC($recipient->email, $recipient->name);
        }
        $mailer->Subject = $message->subject;

        $preparedHtml = $this->htmlPreparer?->prepare($message->htmlBody, $message->embeddedImages);
        $mailer->Body = $preparedHtml->htmlBody ?? $message->htmlBody;
        $mailer->AltBody = trim(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], "\n", $mailer->Body)));

        foreach ($message->attachments as $attachment) {
            if (!$this->attachFile($mailer, $attachment, $log)) {
                return DeliveryResult::failure($this->name, $log);
            }
        }

        foreach (($preparedHtml->embeddedImages ?? $message->embeddedImages) as $embeddedImage) {
            if (!$this->attachEmbeddedImage($mailer, $embeddedImage, $log)) {
                return DeliveryResult::failure($this->name, $log);
            }
        }

        foreach ($message->headers as $name => $value) {
            $mailer->addCustomHeader($name, $value);
        }

        if ($this->configureMailer !== null) {
            ($this->configureMailer)($mailer, $message, $this->config);
        }

        try {
            $mailer->send();
        } catch (\Throwable $exception) {
            $log[] = $exception->getMessage();

            return DeliveryResult::failure($this->name, $log);
        }

        return DeliveryResult::success($this->name, $log);
    }

    private function configureTransport(PHPMailer $mailer): void
    {
        $mailerType = strtolower((string) ($this->config['mailer'] ?? 'smtp'));
        if ($mailerType === 'smtp') {
            $mailer->isSMTP();
            $mailer->Host = (string) ($this->config['host'] ?? '');
            $mailer->Port = (int) ($this->config['port'] ?? 25);
            $mailer->SMTPAuth = (bool) ($this->config['auth'] ?? !empty($this->config['username']));
            $mailer->Username = (string) ($this->config['username'] ?? '');
            $mailer->Password = (string) ($this->config['password'] ?? '');
            if (!empty($this->config['encryption'])) {
                $mailer->SMTPSecure = (string) $this->config['encryption'];
            }
        } else {
            $mailer->Mailer = $mailerType;
        }
    }

    /**
     * @param list<string> $log
     */
    private function attachFile(PHPMailer $mailer, Attachment $attachment, array &$log): bool
    {
        if (!is_file($attachment->path)) {
            $log[] = sprintf('Attachment not found: %s', $attachment->path);

            return false;
        }

        $mailer->addAttachment($attachment->path, $attachment->fileName);

        return true;
    }

    /**
     * @param list<string> $log
     */
    private function attachEmbeddedImage(PHPMailer $mailer, EmbeddedImage $image, array &$log): bool
    {
        if (!is_file($image->path)) {
            $log[] = sprintf('Embedded image not found: %s', $image->path);

            return false;
        }

        $mailer->addEmbeddedImage(
            $image->path,
            $image->name,
            $image->fileName,
            $image->encoding,
            $image->mimeType
        );

        return true;
    }
}
