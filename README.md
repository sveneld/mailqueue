# MailQueue — Move Email Delivery Out of Your Critical Flow

`sveneld/mailqueue` is a Composer package for moving email delivery into a dedicated queue, so your main application flow does not block on SMTP or third-party API calls.

It is built around a legacy-compatible queue model with `mail` as the outbound queue and `mail_log` as the delivery archive.

**The core value is operational resilience:** enqueue first, deliver later, retry when sending fails or quotas are exhausted, and route messages through different delivery systems. Symfony and Yii2 integrations are included as a bonus, not as the main reason the package exists.

## How it works

```mermaid
flowchart LR
    A[Application code] --> B[QueueEnqueuer / QueueMailer]
    B --> C[(mail queue table)]
    C --> D[QueueProcessor]
    D --> E{Transport resolver}
    E --> F[SMTP transport]
    E --> G[API transport]
    E --> H[Deferred transport]
    F --> I[(mail_log)]
    G --> I
    H --> C
```

### Delivery flow

1. Your application creates a message during a business process.
2. The package writes it to the `mail` queue instead of sending it inline.
3. Your main process finishes without waiting for SMTP or external mail APIs.
4. A worker runs `QueueProcessor` or `mailqueue:process` in the background.
5. The resolver selects the best available provider by priority, routing rules, and quotas.
6. Successful deliveries move to `mail_log`; deferred deliveries stay in the queue for retry.

## Features

- framework-agnostic core;
- asynchronous email delivery through a dedicated database queue;
- retry-friendly processing when providers fail or sending limits are exhausted;
- routing between multiple SMTP and API-based delivery systems;
- CC/BCC recipients, stored alongside the message and delivered through every transport (`PhpMailerTransport`, `ResendApiTransport`, `SendPulseApiTransport`);
- `FOR UPDATE SKIP LOCKED` queue claiming for safe multi-worker processing;
- `DatabaseAdapterInterface` with a default `PDO` implementation;
- queue storage compatible with `mail` / `mail_log` tables plus `claimed_at` support;
- pluggable mail transports:
  - `PhpMailerTransport` powered by PHPMailer (SMTP / `mail()` / sendmail);
  - `ResendApiTransport` for the Resend HTTP API;
  - `SendPulseApiTransport` for the SendPulse SMTP-over-HTTP API;
  - `DeferredTransport` for deferred retry fallback;
- quota-aware transport routing with failover;
- `QueueProcessor` and `QueueWorker` for consuming queued messages;
- cleanup of archived send logs and old `mail_log` rows;
- migration stubs for MySQL, PostgreSQL, and Yii2;
- optional framework adapters:
  - `Adapters\Symfony\MailQueueBundle` with configurable routing and `mailqueue:process` command for Symfony;
  - `Adapters\Yii\QueueMailer` as a `yii\mail\BaseMailer` replacement for Yii2;
- `Adapters\Yii\Console\ProcessMailQueueController` for Yii2 queue processing;
- `PhpTemplateRenderer` for plain PHP / custom MVC applications.

## Installation

```bash
composer require sveneld/mailqueue
```

## Package structure

```text
src/
├── Adapters/
│   ├── Symfony/
│   │   ├── Command/
│   │   ├── DependencyInjection/
│   │   ├── Resources/config/
│   │   └── MailQueueBundle.php
│   └── Yii/
│       ├── Console/
│       ├── Migrations/
│       ├── QueueMailer.php
│       └── QueueMessage.php
├── Content/
├── Contract/
├── Database/
├── Maintenance/
├── Message/
├── Processing/
├── Queue/
├── Renderer/
├── Routing/
└── Transport/
```

## Quick start: enqueue a message

```php
use MailQueue\Database\PdoDatabaseAdapter;
use MailQueue\Message\Attachment;
use MailQueue\Message\EmailMessage;
use MailQueue\Message\Recipient;
use MailQueue\Queue\DatabaseQueueStorage;
use MailQueue\Queue\QueueEnqueuer;

$pdo = new PDO($dsn, $user, $password);
$database = new PdoDatabaseAdapter($pdo);
$storage = new DatabaseQueueStorage($database, allowUnsafeSingleConsumer: false);
$enqueuer = new QueueEnqueuer($storage);

$message = new EmailMessage(
    recipient: new Recipient('user@example.com', 'Example User'),
    subject: 'Welcome',
    htmlBody: '<h1>Hello</h1>',
    type: 'registration',
    priority: 3,
    attachments: [new Attachment('/var/app/files/invoice.pdf')],
    cc: [new Recipient('manager@example.com', 'Manager')],
    bcc: [new Recipient('audit@example.com')],
);

$enqueuer->enqueue($message);
```

## Quick start: process the queue

```php
use MailQueue\Database\PdoDatabaseAdapter;
use MailQueue\Content\HtmlInlineImagePreparer;
use MailQueue\Maintenance\MailLogCleanup;
use MailQueue\Processing\QueueProcessor;
use MailQueue\Processing\QueueWorker;
use MailQueue\Queue\DatabaseQueueStorage;
use MailQueue\Routing\ConfigurableTransportResolver;
use MailQueue\Routing\TransportRoute;
use MailQueue\Transport\PhpMailerTransport;
use MailQueue\Transport\SendPulseApiTransport;
use Psr\Log\NullLogger;

$storage = new DatabaseQueueStorage(new PdoDatabaseAdapter($pdo));
$resolver = new ConfigurableTransportResolver($storage, [
    new TransportRoute('gmail', priority: 10, recipientDomains: ['example.com'], messageTypes: ['internal']),
    new TransportRoute('sendpulse', priority: 20, hourlyLimit: 40),
    new TransportRoute('phpmailer', priority: 25),
    new TransportRoute('default', priority: 30),
]);

$worker = new QueueWorker(
    new QueueProcessor(
        storage: $storage,
        resolver: $resolver,
        transports: [
            'gmail' => new PhpMailerTransport('gmail', [
                'from' => 'example@example.com',
                'fromName' => 'Example',
                'host' => 'smtp.gmail.com',
                'port' => 587,
                'mailer' => 'smtp',
                'encryption' => 'tls',
                'username' => 'example@example.com',
            ], function (\PHPMailer\PHPMailer\PHPMailer $mailer): void {
                // Configure XOAUTH2, DKIM, or other PHPMailer-specific options here.
            }, new HtmlInlineImagePreparer('https://example.com', __DIR__ . '/public')),
            'sendpulse' => new SendPulseApiTransport(
                clientId: 'sendpulse-client-id',
                clientSecret: 'sendpulse-client-secret',
                from: 'example@example.com',
                fromName: 'Example',
            ),
            'phpmailer' => new PhpMailerTransport('phpmailer', [
                'from' => 'example@example.com',
                'fromName' => 'Example',
                'host' => 'smtp.example.com',
                'port' => 587,
                'mailer' => 'smtp',
                'encryption' => 'tls',
                'username' => 'example@example.com',
                'password' => 'secret',
            ]),
            'default' => new PhpMailerTransport('default', [
                'from' => 'example@example.com',
                'fromName' => 'Example',
                'host' => 'smtp.example.com',
                'port' => 587,
                'mailer' => 'smtp',
                'encryption' => 'tls',
                'username' => 'example@example.com',
                'password' => 'secret',
            ]),
        ],
        logger: new NullLogger(),
    ),
    new MailLogCleanup($storage),
);

$report = $worker->run(limit: 5);
```

`sendpulse` here uses `SendPulseApiTransport` — SendPulse's SMTP-over-HTTP API
(`https://sendpulse.com/integrations/api/smtp`), not raw SMTP. `phpmailer` is a second,
plain PHPMailer/SMTP-based example (what used to be labeled `sendpulse` before this package
had a real SendPulse API transport) to show two SMTP-style transports side by side; `default`
is the final SMTP catch-all.

No `deferred` transport needs to be registered: if every candidate transport fails or none
match, the message simply stays in the queue with `status = 'new'` for the next worker run
to retry. `DeferredTransport` (see [Transport routing and quotas](#transport-routing-and-quotas))
is only useful if you want that outcome to produce a distinct log entry.

## Queue schema

Use the provided migration stubs:

- `migrations/mysql/001_create_mail_queue_tables.sql`
- `migrations/postgresql/001_create_mail_queue_tables.sql`
- `MailQueue\Adapters\Yii\Migrations\M240711000000CreateMailQueueTables`

`DatabaseQueueStorage` expects `mail` and `mail_log` tables plus a nullable `claimed_at` column in `mail`. Multi-worker processing requires a database that supports `SELECT ... FOR UPDATE SKIP LOCKED` such as MySQL 8+ or PostgreSQL. If your database cannot do that, provide your own `QueueStorageInterface` implementation or explicitly opt into single-consumer mode.

## Symfony bundle

The package includes `MailQueue\Adapters\Symfony\MailQueueBundle`, a configurable routing tree, and a ready-to-use console command.

### Enable the bundle

Register the bundle in `config/bundles.php`:

```php
return [
    // ...
    MailQueue\Adapters\Symfony\MailQueueBundle::class => ['all' => true],
];
```

### Configure transports, routing, and cleanup

The bundle configuration declares transport credentials directly — the bundle registers a
`MailTransportInterface` service per entry under `mail_queue.transports` and wires them all
into `QueueProcessor` automatically. Three transport types are supported, each with its own
validated option set (not a free-form array):

- `phpmailer` — configured under a `phpmailer:` key: `from` (required), `from_name`, `host`,
  `port` (default `25`), `mailer` (`smtp` / `mail` / `sendmail`, default `smtp`),
  `encryption`, `username`, `password`, `auth`, `timeout` (default `300`), `debug`
  (default `0`), `reply_to`;
- `resend_api` — configured under a `resend_api:` key: `api_key` and `from` (required),
  `from_name`, `endpoint` (default `https://api.resend.com`), `reply_to`, `timeout`
  (default `30`);
- `sendpulse_api` — configured under a `sendpulse_api:` key, for SendPulse's SMTP-over-HTTP
  API (`https://sendpulse.com/integrations/api/smtp`): `client_id`, `client_secret`, and
  `from` (required), `from_name`, `endpoint` (default `https://api.sendpulse.com`),
  `reply_to`, `timeout` (default `30`). Credentials are OAuth2 client credentials from the
  SendPulse dashboard, not an SMTP username/password.

There is no `deferred` transport type to configure: when every candidate transport fails or
none match, the message simply stays in the queue with `status = 'new'` for the next worker
run to retry — no separate registration needed.

Example `config/packages/mail_queue.yaml`:

```yaml
mail_queue:
  tables:
    queue: mail
    log: mail_log
  processing:
    stale_after_seconds: 600
  cleanup:
    clear_send_logs_after_days: 30
    delete_archived_messages_after_days: 90
    batch_size: 500
  transports:
    gmail:
      type: phpmailer
      phpmailer:
        from: 'example@example.com'
        from_name: 'Example'
        host: 'smtp.gmail.com'
        port: 587
        mailer: 'smtp'
        encryption: 'tls'
        username: 'example@example.com'
        password: '%env(GMAIL_SMTP_PASSWORD)%'
    sendpulse:
      type: sendpulse_api
      sendpulse_api:
        client_id: '%env(SENDPULSE_CLIENT_ID)%'
        client_secret: '%env(SENDPULSE_CLIENT_SECRET)%'
        from: 'example@example.com'
        from_name: 'Example'
    phpmailer:
      type: phpmailer
      phpmailer:
        from: 'example@example.com'
        from_name: 'Example'
        host: 'smtp.example.com'
        port: 587
        mailer: 'smtp'
        encryption: 'tls'
        username: 'example@example.com'
        password: '%env(BACKUP_SMTP_PASSWORD)%'
    default:
      type: resend_api
      resend_api:
        api_key: '%env(RESEND_API_KEY)%'
        from: 'example@example.com'
  routing:
    - transport: gmail
      priority: 10
      domains: ['example.com']
      message_types: ['internal']
    - transport: sendpulse
      priority: 20
      hourly_limit: 40
    - transport: phpmailer
      priority: 25
    - transport: default
      priority: 30
```

`sendpulse`, `phpmailer`, and `default` all have no `domains`/`message_types` filters, so any
one of them already matches any message — that is what makes `default` a catch-all last
resort here without needing `processing.fallback_transport` at all.

Each entry under `mail_queue.transports` becomes a container service named
`mail_queue.transport.<name>` (e.g. `mail_queue.transport.gmail`), so it can still be
decorated or overridden like any other Symfony service if you need custom PHPMailer
configuration (DKIM, XOAUTH2, etc.) beyond what the `phpmailer`/`resend_api`/`sendpulse_api`
options expose.

### Register the database adapter

The PDO connection is application-specific, so it is the one service you still wire by hand
in `config/services.yaml`:

```yaml
services:
  MailQueue\Database\PdoDatabaseAdapter:
    arguments:
      $pdo: '@app.mailqueue_pdo'
```

Once the database adapter and transports are configured, the bundle command can process
queued mail and clean up old archive data:

```bash
bin/console mailqueue:process --limit=20
```

## Yii2 mailer replacement

The package includes `MailQueue\Adapters\Yii\QueueMailer`, which is intended to replace the standard Yii2 mailer component when you want `compose(...)->send()` to enqueue messages instead of sending them immediately.

### Example configuration

```php
use MailQueue\Database\PdoDatabaseAdapter;
use MailQueue\Queue\DatabaseQueueStorage;
use MailQueue\Queue\QueueEnqueuer;
use MailQueue\Adapters\Yii\QueueMailer;
use yii\di\Instance;

return [
    'container' => [
        'singletons' => [
            PdoDatabaseAdapter::class => static fn () => new PdoDatabaseAdapter(Yii::$app->db->pdo),
            DatabaseQueueStorage::class => static fn ($container) => new DatabaseQueueStorage($container->get(PdoDatabaseAdapter::class)),
            QueueEnqueuer::class => static fn ($container) => new QueueEnqueuer($container->get(DatabaseQueueStorage::class)),
        ],
    ],
    'components' => [
        'mailer' => [
            'class' => QueueMailer::class,
            'enqueuer' => Instance::of(QueueEnqueuer::class),
            'viewPath' => '@app/mail',
            'htmlLayout' => '@app/mail/layouts/html',
            'textLayout' => '@app/mail/layouts/text',
            'messageType' => 'other',
            'priority' => 3,
        ],
    ],
];
```

After that, existing Yii2 mail code can continue to call:

```php
Yii::$app->mailer
    ->compose('welcome', ['user' => $user])
    ->setTo($user->email)
    ->setSubject('Welcome')
    ->send();
```

### Process the queue from a Yii2 console application

`QueueMailer` only enqueues messages — it never sends anything. Delivery still needs a
`QueueWorker` built from real transports, wired the same way as in
[Quick start: process the queue](#quick-start-process-the-queue), then exposed to
`MailQueue\Adapters\Yii\Console\ProcessMailQueueController` through the DI container. Yii2 has
no bundle-style configuration schema, so this is plain PHP in your console config:

```php
// config/console.php
use MailQueue\Adapters\Yii\Console\ProcessMailQueueController;
use MailQueue\Database\PdoDatabaseAdapter;
use MailQueue\Maintenance\MailLogCleanup;
use MailQueue\Processing\QueueProcessor;
use MailQueue\Processing\QueueWorker;
use MailQueue\Queue\DatabaseQueueStorage;
use MailQueue\Routing\ConfigurableTransportResolver;
use MailQueue\Routing\TransportRoute;
use MailQueue\Transport\PhpMailerTransport;
use MailQueue\Transport\SendPulseApiTransport;
use Psr\Log\NullLogger;
use yii\di\Instance;

return [
    'container' => [
        'singletons' => [
            PdoDatabaseAdapter::class => static fn () => new PdoDatabaseAdapter(Yii::$app->db->pdo),
            DatabaseQueueStorage::class => static fn ($container) => new DatabaseQueueStorage($container->get(PdoDatabaseAdapter::class)),
            QueueWorker::class => static function ($container) {
                $storage = $container->get(DatabaseQueueStorage::class);
                $resolver = new ConfigurableTransportResolver($storage, [
                    new TransportRoute('gmail', priority: 10, recipientDomains: ['example.com']),
                    new TransportRoute('sendpulse', priority: 20, hourlyLimit: 40),
                    new TransportRoute('default', priority: 30),
                ]);

                return new QueueWorker(
                    new QueueProcessor(
                        storage: $storage,
                        resolver: $resolver,
                        transports: [
                            'gmail' => new PhpMailerTransport('gmail', [
                                'from' => 'example@example.com',
                                'host' => 'smtp.gmail.com',
                                'port' => 587,
                                'mailer' => 'smtp',
                                'encryption' => 'tls',
                                'username' => 'example@example.com',
                                'password' => 'secret',
                            ]),
                            'sendpulse' => new SendPulseApiTransport(
                                clientId: 'sendpulse-client-id',
                                clientSecret: 'sendpulse-client-secret',
                                from: 'example@example.com',
                            ),
                            'default' => new PhpMailerTransport('default', [
                                'from' => 'example@example.com',
                                'host' => 'smtp.example.com',
                                'port' => 587,
                                'mailer' => 'smtp',
                                'encryption' => 'tls',
                                'username' => 'example@example.com',
                                'password' => 'secret',
                            ]),
                        ],
                        logger: new NullLogger(),
                    ),
                    new MailLogCleanup($storage),
                );
            },
        ],
    ],
    'controllerMap' => [
        'mailqueue' => [
            'class' => ProcessMailQueueController::class,
            'worker' => Instance::of(QueueWorker::class),
        ],
    ],
];
```

Then process the queue with:

```bash
yii mailqueue --limit=20
```

### Yii2 behavior notes

- each resolved `to` / `cc` / `bcc` recipient is enqueued as an individual queue row;
- the queue transport remains the authoritative sender, so message-specific `from` values are preserved only as metadata;
- `attach()` and `embed()` are supported for file-based assets;
- `attachContent()` and `embedContent()` are intentionally unsupported and throw explicit exceptions.
- use `MailQueue\Adapters\Yii\Console\ProcessMailQueueController` to process the queue inside Yii2 console applications.

## Database layer

The package deliberately separates queue logic from the database implementation.

### Default implementation

- `MailQueue\Database\PdoDatabaseAdapter`

### Supported extension strategy

`DatabaseAdapterInterface` can be implemented on top of:

- Doctrine DBAL / ORM;
- Yii DB / ActiveRecord / query layer;
- any custom database abstraction used by a legacy framework.

The queue, routing, and transport layers do not depend on a specific ORM or framework.

## Transport routing and quotas

`ConfigurableTransportResolver` accepts ordered `TransportRoute` definitions. Each route can define:

- transport name;
- numeric priority;
- recipient domain filters;
- message type filters;
- hourly, daily, and monthly send limits.

When a route is exhausted, the resolver skips it and moves to the next matching transport. This makes it possible to model flows such as:

1. send internal mail through Gmail;
2. send external mail through SendPulse until an hourly quota is exhausted;
3. fall back to the default SMTP transport;
4. end with a deferred transport that leaves the message in the queue for a later retry.

`DeferredTransport` is intentionally non-delivering: it returns a failed delivery result so the processor releases the message back to `new`. This is useful when you want quota exhaustion or temporary routing gaps to defer delivery instead of silently dropping mail.

## Template rendering

`PhpTemplateRenderer` is included for plain PHP template files and optional layout wrapping:

```php
use MailQueue\Renderer\PhpTemplateRenderer;

$renderer = new PhpTemplateRenderer(__DIR__ . '/templates');
$html = $renderer->render('mail/welcome.php', ['name' => 'Alice'], 'layouts/mail.php');
```

## Compatibility with existing queue payloads

To stay compatible with legacy codebases, the package writes the `attachments` column as JSON with both the legacy and newer attachment keys:

```json
{
  "attachment": ["/abs/path/file.pdf"],
  "attachments": ["/abs/path/file.pdf"],
  "images": [
    {
      "path": "/abs/path/logo.png",
      "name": "logo",
      "filename": "logo.png",
      "encoding": "base64",
      "mimetype": "image/png"
    }
  ],
  "headers": {
    "X-Postmaster-Msgtype": "registration"
  },
  "meta": {
    "source": "frontend"
  }
}
```

Both `attachment` and `attachments` are preserved intentionally for migration safety.

## Migration notes

### Symfony

1. Apply one of the shipped SQL migrations.
2. Replace the current queue writer with `QueueEnqueuer`.
3. Register `MailQueue\Adapters\Symfony\MailQueueBundle`, configure `mail_queue.routing`, and wire transport services.
4. Use `bin/console mailqueue:process` as the queue consumer command.

### Yii2

1. Apply the Yii migration or the shipped SQL migration.
2. Replace the existing `mailer` component with `MailQueue\Adapters\Yii\QueueMailer`.
3. Keep current mail views and pass rendered HTML into queued messages automatically through `compose()`.
4. Use `MailQueue\Adapters\Yii\Console\ProcessMailQueueController` or another worker process to deliver queued mail.

### Plain PHP / custom MVC

1. Apply one of the shipped SQL migrations.
2. Replace direct queue inserts/selects with `DatabaseQueueStorage`.
3. Move cron-style queue consumption into `QueueWorker`.
4. Add API transports, such as `ResendApiTransport`, behind the same transport contract used by SMTP senders.

## Testing

The package includes PHPUnit coverage for:

- queue payload compatibility;
- queue storage round trips, cleanup, and delivery counters;
- transport resolution and quota fallback;
- queue processing with success/failure scenarios;
- PHP template rendering;
- inline image preparation behavior;
- Symfony bundle configuration and commands;
- Yii2 mailer and queue controller adapters;
- SMTP and API transports (`PhpMailerTransport`, `ResendApiTransport`, `SendPulseApiTransport`, `DeferredTransport`).

Run the test suite with:

```bash
composer test
```

Static analysis (PHPStan, level 8) can be run with:

```bash
composer phpstan
```
