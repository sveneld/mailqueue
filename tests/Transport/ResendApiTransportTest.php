<?php

declare(strict_types=1);

namespace MailQueue\Tests\Transport;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use MailQueue\Message\Attachment;
use MailQueue\Message\EmailMessage;
use MailQueue\Message\Recipient;
use MailQueue\Transport\ResendApiTransport;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class ResendApiTransportTest extends TestCase
{
    private function transportWithMock(MockHandler $mock, string $apiKey = 'secret-key'): ResendApiTransport
    {
        return new ResendApiTransport(
            apiKey: $apiKey,
            from: 'shop@example.com',
            fromName: 'Shop',
            httpClient: new Client(['handler' => HandlerStack::create($mock)]),
        );
    }

    #[TestDox('Successful API response is reported as a successful delivery')]
    public function testSuccessfulDelivery(): void
    {
        $mock = new MockHandler([new Response(200, [], json_encode(['id' => 'abc123'], JSON_THROW_ON_ERROR))]);
        $transport = $this->transportWithMock($mock);

        $message = new EmailMessage(
            recipient: new Recipient('user@example.com', 'User'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
        );

        $result = $transport->send($message);

        self::assertTrue($result->successful);
        self::assertSame('abc123', $result->meta['providerId']);

        $lastRequest = $mock->getLastRequest();
        self::assertNotNull($lastRequest);
        self::assertSame('POST', $lastRequest->getMethod());
        self::assertSame('https://api.resend.com/emails', (string) $lastRequest->getUri());
        self::assertSame('Bearer secret-key', $lastRequest->getHeaderLine('Authorization'));

        $payload = json_decode((string) $lastRequest->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Shop <shop@example.com>', $payload['from']);
        self::assertSame(['user@example.com'], $payload['to']);
        self::assertSame('Welcome', $payload['subject']);
    }

    #[TestDox('CC/BCC recipients are included in the request payload, with names formatted as "Name <email>"')]
    public function testCcAndBccAreIncludedInPayload(): void
    {
        $mock = new MockHandler([new Response(200, [], json_encode(['id' => 'abc123'], JSON_THROW_ON_ERROR))]);
        $transport = $this->transportWithMock($mock);

        $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com', 'User'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
            cc: [new Recipient('manager@example.com', 'Manager')],
            bcc: [new Recipient('audit@example.com')],
        ));

        $lastRequest = $mock->getLastRequest();
        self::assertNotNull($lastRequest);
        $payload = json_decode((string) $lastRequest->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(['Manager <manager@example.com>'], $payload['cc']);
        self::assertSame(['audit@example.com'], $payload['bcc']);
    }

    #[TestDox('Missing cc/bcc keeps the request payload without cc/bcc keys')]
    public function testMissingCcAndBccOmitsKeysFromPayload(): void
    {
        $mock = new MockHandler([new Response(200, [], json_encode(['id' => 'abc123'], JSON_THROW_ON_ERROR))]);
        $transport = $this->transportWithMock($mock);

        $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com', 'User'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
        ));

        $lastRequest = $mock->getLastRequest();
        self::assertNotNull($lastRequest);
        $payload = json_decode((string) $lastRequest->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertArrayNotHasKey('cc', $payload);
        self::assertArrayNotHasKey('bcc', $payload);
    }

    #[TestDox('Non-2xx API response is reported as a failed delivery')]
    public function testHttpErrorResponseFails(): void
    {
        $mock = new MockHandler([new Response(422, [], json_encode(['message' => 'invalid recipient'], JSON_THROW_ON_ERROR))]);
        $transport = $this->transportWithMock($mock);

        $result = $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
        ));

        self::assertFalse($result->successful);
        self::assertStringContainsString('HTTP 422', implode(' ', $result->log));
    }

    #[TestDox('Transport-level exceptions are caught and reported as a failed delivery')]
    public function testHttpClientExceptionFails(): void
    {
        $mock = new MockHandler([
            new ConnectException('connection refused', new Request('POST', 'https://api.resend.com/emails')),
        ]);
        $transport = $this->transportWithMock($mock);

        $result = $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
        ));

        self::assertFalse($result->successful);
        self::assertStringContainsString('connection refused', implode(' ', $result->log));
    }

    #[TestDox('Missing attachment file fails delivery without contacting the API')]
    public function testMissingAttachmentFailsWithoutRequest(): void
    {
        $mock = new MockHandler();
        $transport = $this->transportWithMock($mock);

        $result = $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
            attachments: [new Attachment('/nonexistent/invoice.pdf')],
        ));

        self::assertFalse($result->successful);
        self::assertNull($mock->getLastRequest());
        self::assertStringContainsString('Attachment not found', implode(' ', $result->log));
    }
}
