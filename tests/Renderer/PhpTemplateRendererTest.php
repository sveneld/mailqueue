<?php

declare(strict_types=1);

namespace MailQueue\Tests\Renderer;

use MailQueue\Renderer\PhpTemplateRenderer;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class PhpTemplateRendererTest extends TestCase
{
    #[TestDox('PHP template renderer supports wrapping body output in a layout')]
    public function testRendererSupportsLayoutWrapping(): void
    {
        $renderer = new PhpTemplateRenderer(__DIR__ . '/../Fixtures/templates');
        $output = $renderer->render('body.php', ['name' => 'Mailer'], 'layout.php');

        self::assertStringContainsString('<main>Hello, Mailer!</main>', $output);
        self::assertStringContainsString('<html>', $output);
    }

    #[TestDox('PHP template renderer rejects path traversal outside the template root')]
    public function testRendererRejectsPathTraversal(): void
    {
        $renderer = new PhpTemplateRenderer(__DIR__ . '/../Fixtures/templates');

        $this->expectException(\RuntimeException::class);
        $renderer->render('../Support/FakeTransport.php');
    }
}
