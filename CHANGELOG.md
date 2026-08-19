# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `MailQueue\Support\Scalars`: internal helper for narrowing `mixed` values (JSON-decoded
  payloads, PDO fetch results, CLI option values) into concrete scalar/array types, used to
  raise static analysis to PHPStan level 9 (see Changed below) without blind `(string)`/`(int)`
  casts or array access on `mixed`
- `MailQueue\Transport\SendPulseApiTransport`: a real SendPulse SMTP-over-HTTP API transport
  (OAuth2 client-credentials auth, `POST /smtp/emails`), replacing the previous documentation
  examples that used `PhpMailerTransport` against SendPulse's SMTP relay under the `sendpulse`
  name (those examples are now labeled `phpmailer`)
- `mail_queue.transports` Symfony bundle configuration: declare `phpmailer`, `resend_api`, and
  `sendpulse_api` transport credentials directly in YAML, each with its own validated option
  set, instead of hand-wiring services
- documented wiring a `QueueWorker` with real transports for
  `MailQueue\Adapters\Yii\Console\ProcessMailQueueController` in a Yii2 console application
- PHPStan (level 9, the strictest level available) static analysis, wired into `composer phpstan` and CI
- PHPUnit coverage for `DeferredTransport`, `ResendApiTransport`, `PhpMailerTransport`, and
  `SendPulseApiTransport`

### Fixed

- the Symfony bundle's `QueueProcessor` transport wiring, previously documented with a
  `!service_locator` example that doesn't match its `array $transports` constructor
  parameter and would fail at runtime

## [0.1.0] - 2026-07-11

### Added

- initial framework-agnostic mail queue core
- PDO-based queue storage for `mail` / `mail_log`
- SMTP and API transports
- Symfony adapter with `MailQueueBundle` and `mailqueue:process` command
- Yii adapter with `QueueMailer` replacement
- PHPUnit coverage for core behavior and framework integration points
