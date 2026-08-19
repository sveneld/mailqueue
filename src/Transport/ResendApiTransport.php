<?php

declare(strict_types=1);

namespace MailQueue\Transport;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use MailQueue\Contract\MailTransportInterface;
use MailQueue\Message\DeliveryResult;
use MailQueue\Message\EmailMessage;
use MailQueue\Message\Recipient;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

class ResendApiTransport implements MailTransportInterface
{
    use HttpApiTransportSupport;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $from,
        private readonly ?string $fromName = null,
        private readonly string $endpoint = 'https://api.resend.com',
        private readonly string $name = 'resend',
        private readonly ?string $replyTo = null,
        private readonly int $timeout = 30,
        private readonly ?ClientInterface $httpClient = null,
        private readonly ?RequestFactoryInterface $requestFactory = null,
        private readonly ?StreamFactoryInterface $streamFactory = null,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function send(EmailMessage $message): DeliveryResult
    {
        $payload = [
            'from' => $this->fromName !== null ? sprintf('%s <%s>', $this->fromName, $this->from) : $this->from,
            'to' => [$message->recipient->email],
            'subject' => $message->subject,
            'html' => $message->htmlBody,
            'text' => $this->plainTextFromHtml($message->htmlBody),
        ];

        if ($this->replyTo !== null) {
            $payload['reply_to'] = $this->replyTo;
        }

        if ($message->cc !== []) {
            $payload['cc'] = array_map($this->formatRecipient(...), $message->cc);
        }

        if ($message->bcc !== []) {
            $payload['bcc'] = array_map($this->formatRecipient(...), $message->bcc);
        }

        if ($message->headers !== []) {
            $payload['headers'] = $message->headers;
        }

        $attachments = $this->readAttachments($message->attachments);
        if ($attachments['failed'] !== []) {
            return DeliveryResult::failure($this->name, $attachments['failed']);
        }

        if ($attachments['items'] !== []) {
            $payload['attachments'] = array_map(
                static fn (array $item): array => [
                    'filename' => $item['filename'],
                    'content' => $item['content'],
                    'content_type' => $item['mimeType'],
                ],
                $attachments['items']
            );
        }

        $log = ['POST ' . rtrim($this->endpoint, '/') . '/emails'];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $request = ($this->requestFactory ?? new HttpFactory())
            ->createRequest('POST', rtrim($this->endpoint, '/') . '/emails')
            ->withHeader('Authorization', 'Bearer ' . $this->apiKey)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json')
            ->withBody(($this->streamFactory ?? new HttpFactory())->createStream($body));

        try {
            $response = ($this->httpClient ?? new Client(['timeout' => $this->timeout]))->sendRequest($request);
        } catch (ClientExceptionInterface $exception) {
            $log[] = $exception->getMessage();

            return DeliveryResult::failure($this->name, $log);
        }

        $status = $response->getStatusCode();
        $responseBody = (string) $response->getBody();

        $log[] = 'HTTP ' . $status;
        $decoded = json_decode($responseBody, true);
        if (is_array($decoded)) {
            $log[] = 'Response: ' . json_encode($decoded, JSON_UNESCAPED_SLASHES);
        }

        if ($status >= 200 && $status < 300 && is_array($decoded) && isset($decoded['id'])) {
            return DeliveryResult::success($this->name, $log, ['providerId' => (string) $decoded['id']]);
        }

        return DeliveryResult::failure($this->name, $log);
    }

    private function formatRecipient(Recipient $recipient): string
    {
        return $recipient->name !== '' ? sprintf('%s <%s>', $recipient->name, $recipient->email) : $recipient->email;
    }
}
