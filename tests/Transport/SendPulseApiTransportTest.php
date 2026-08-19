<?php

declare(strict_types=1);

namespace MailQueue\Tests\Transport;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use MailQueue\Message\Attachment;
use MailQueue\Message\EmailMessage;
use MailQueue\Message\Recipient;
use MailQueue\Transport\SendPulseApiTransport;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

class SendPulseApiTransportTest extends TestCase
{
    private function oauthResponse(): Response
    {
        return new Response(200, [], json_encode(['access_token' => 'oauth-token', 'expires_in' => 3600], JSON_THROW_ON_ERROR));
    }

    private function transportWithMock(MockHandler $mock): SendPulseApiTransport
    {
        return new SendPulseApiTransport(
            clientId: 'client-id',
            clientSecret: 'client-secret',
            from: 'shop@example.com',
            fromName: 'Shop',
            httpClient: new Client(['handler' => HandlerStack::create($mock)]),
        );
    }

    #[TestDox('Successful API response is reported as a successful delivery, using the expected OAuth and email payload')]
    public function testSuccessfulDelivery(): void
    {
        $requests = [];
        $mock = new MockHandler([
            $this->oauthResponse(),
            new Response(200, [], json_encode(['result' => true, 'id' => 'msg123'], JSON_THROW_ON_ERROR)),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push(Middleware::history($requests));
        $transport = new SendPulseApiTransport(
            clientId: 'client-id',
            clientSecret: 'client-secret',
            from: 'shop@example.com',
            fromName: 'Shop',
            httpClient: new Client(['handler' => $handlerStack]),
        );

        $result = $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com', 'User'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
        ));

        self::assertTrue($result->successful);
        self::assertSame('msg123', $result->meta['providerId']);

        /** @var array<int, array{request: RequestInterface}> $requests */
        self::assertCount(2, $requests);

        $tokenRequest = $requests[0]['request'];
        self::assertSame('https://api.sendpulse.com/oauth/access_token', (string) $tokenRequest->getUri());
        $tokenPayload = json_decode((string) $tokenRequest->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('client_credentials', $tokenPayload['grant_type']);
        self::assertSame('client-id', $tokenPayload['client_id']);
        self::assertSame('client-secret', $tokenPayload['client_secret']);

        $emailRequest = $requests[1]['request'];
        self::assertSame('https://api.sendpulse.com/smtp/emails', (string) $emailRequest->getUri());
        self::assertSame('Bearer oauth-token', $emailRequest->getHeaderLine('Authorization'));

        $payload = json_decode((string) $emailRequest->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Welcome', $payload['email']['subject']);
        self::assertSame(['email' => 'shop@example.com', 'name' => 'Shop'], $payload['email']['from']);
        self::assertSame([['email' => 'user@example.com', 'name' => 'User']], $payload['email']['to']);
        self::assertSame(base64_encode('<p>Hello</p>'), $payload['email']['html']);
    }

    #[TestDox('CC/BCC recipients are included in the email payload')]
    public function testCcAndBccAreIncludedInPayload(): void
    {
        $mock = new MockHandler([
            $this->oauthResponse(),
            new Response(200, [], json_encode(['result' => true, 'id' => 'msg123'], JSON_THROW_ON_ERROR)),
        ]);
        $transport = $this->transportWithMock($mock);

        $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com', 'User'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
            cc: [new Recipient('manager@example.com', 'Manager')],
            bcc: [new Recipient('audit@example.com')],
        ));

        $emailRequest = $mock->getLastRequest();
        self::assertNotNull($emailRequest);
        $payload = json_decode((string) $emailRequest->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([['email' => 'manager@example.com', 'name' => 'Manager']], $payload['email']['cc']);
        self::assertSame([['email' => 'audit@example.com']], $payload['email']['bcc']);
    }

    #[TestDox('A failed OAuth token request is reported as a failed delivery')]
    public function testOAuthFailureFailsDelivery(): void
    {
        $mock = new MockHandler([
            new Response(401, [], json_encode(['message' => 'invalid client'], JSON_THROW_ON_ERROR)),
        ]);
        $transport = $this->transportWithMock($mock);

        $result = $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
        ));

        self::assertFalse($result->successful);
        self::assertStringContainsString('SendPulse OAuth token request failed', implode(' ', $result->log));
    }

    #[TestDox('Non-2xx API response is reported as a failed delivery')]
    public function testHttpErrorResponseFails(): void
    {
        $mock = new MockHandler([
            $this->oauthResponse(),
            new Response(422, [], json_encode(['message' => 'invalid recipient'], JSON_THROW_ON_ERROR)),
        ]);
        $transport = $this->transportWithMock($mock);

        $result = $transport->send(new EmailMessage(
            recipient: new Recipient('user@example.com'),
            subject: 'Welcome',
            htmlBody: '<p>Hello</p>',
        ));

        self::assertFalse($result->successful);
        self::assertStringContainsString('HTTP 422', implode(' ', $result->log));
    }

    #[TestDox('Transport-level exceptions while sending are caught and reported as a failed delivery')]
    public function testHttpClientExceptionFails(): void
    {
        $mock = new MockHandler([
            $this->oauthResponse(),
            new ConnectException('connection refused', new Request('POST', 'https://api.sendpulse.com/smtp/emails')),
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

    #[TestDox('Transport name is returned as configured')]
    public function testName(): void
    {
        $transport = new SendPulseApiTransport(
            clientId: 'client-id',
            clientSecret: 'client-secret',
            from: 'shop@example.com',
            name: 'sendpulse',
        );

        self::assertSame('sendpulse', $transport->name());
    }
}
