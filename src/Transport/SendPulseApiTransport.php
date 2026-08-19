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

/**
 * SendPulse SMTP API transport (https://sendpulse.com/integrations/api/smtp).
 */
class SendPulseApiTransport implements MailTransportInterface
{
    use HttpApiTransportSupport;

    /**
     * Cached in-process only: a fresh worker process re-authenticates once on its first send().
     */
    private ?string $accessToken = null;
    private int $accessTokenExpiresAt = 0;

    public function __construct(
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $from,
        private readonly ?string $fromName = null,
        private readonly string $endpoint = 'https://api.sendpulse.com',
        private readonly string $name = 'sendpulse_api',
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
        $attachments = $this->readAttachments($message->attachments);
        if ($attachments['failed'] !== []) {
            return DeliveryResult::failure($this->name, $attachments['failed']);
        }

        $client = $this->httpClient ?? new Client(['timeout' => $this->timeout]);
        $requestFactory = $this->requestFactory ?? new HttpFactory();
        $streamFactory = $this->streamFactory ?? new HttpFactory();

        try {
            $accessToken = $this->ensureAccessToken($client, $requestFactory, $streamFactory);
        } catch (\Throwable $exception) {
            return DeliveryResult::failure($this->name, [$exception->getMessage()]);
        }

        $email = [
            'subject' => $message->subject,
            'from' => $this->addressPayload($this->from, $this->fromName),
            'to' => [$this->addressPayload($message->recipient->email, $message->recipient->name)],
            'html' => base64_encode($message->htmlBody),
            'text' => $this->plainTextFromHtml($message->htmlBody),
        ];

        if ($this->replyTo !== null) {
            $email['reply_to'] = $this->addressPayload($this->replyTo);
        }

        if ($message->cc !== []) {
            $email['cc'] = array_map(
                fn (Recipient $recipient): array => $this->addressPayload($recipient->email, $recipient->name),
                $message->cc
            );
        }

        if ($message->bcc !== []) {
            $email['bcc'] = array_map(
                fn (Recipient $recipient): array => $this->addressPayload($recipient->email, $recipient->name),
                $message->bcc
            );
        }

        if ($attachments['items'] !== []) {
            $email['attachments_binary'] = array_combine(
                array_map(static fn (array $item): string => $item['filename'], $attachments['items']),
                array_map(static fn (array $item): string => $item['content'], $attachments['items'])
            );
        }

        $log = ['POST ' . rtrim($this->endpoint, '/') . '/smtp/emails'];
        $body = json_encode(['email' => $email], JSON_THROW_ON_ERROR);
        $request = $requestFactory
            ->createRequest('POST', rtrim($this->endpoint, '/') . '/smtp/emails')
            ->withHeader('Authorization', 'Bearer ' . $accessToken)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json')
            ->withBody($streamFactory->createStream($body));

        try {
            $response = $client->sendRequest($request);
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

        if ($status >= 200 && $status < 300 && is_array($decoded) && ($decoded['result'] ?? false) === true) {
            return DeliveryResult::success($this->name, $log, ['providerId' => (string) ($decoded['id'] ?? '')]);
        }

        return DeliveryResult::failure($this->name, $log);
    }

    /**
     * @return array{email: string, name?: string}
     */
    private function addressPayload(string $email, ?string $name = null): array
    {
        return $name !== null && $name !== '' ? ['email' => $email, 'name' => $name] : ['email' => $email];
    }

    private function ensureAccessToken(
        ClientInterface $client,
        RequestFactoryInterface $requestFactory,
        StreamFactoryInterface $streamFactory,
    ): string {
        if ($this->accessToken !== null && $this->accessTokenExpiresAt > time()) {
            return $this->accessToken;
        }

        $body = json_encode([
            'grant_type' => 'client_credentials',
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ], JSON_THROW_ON_ERROR);

        $request = $requestFactory
            ->createRequest('POST', rtrim($this->endpoint, '/') . '/oauth/access_token')
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json')
            ->withBody($streamFactory->createStream($body));

        $response = $client->sendRequest($request);
        $decoded = json_decode((string) $response->getBody(), true);

        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300 || !is_array($decoded) || !isset($decoded['access_token'])) {
            throw new \RuntimeException(sprintf('SendPulse OAuth token request failed with HTTP %d.', $response->getStatusCode()));
        }

        $this->accessToken = (string) $decoded['access_token'];
        $this->accessTokenExpiresAt = time() + (int) ($decoded['expires_in'] ?? 3600) - 30;

        return $this->accessToken;
    }
}
