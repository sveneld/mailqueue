<?php

declare(strict_types=1);

namespace MailQueue\Tests\Content;

use MailQueue\Content\HtmlInlineImagePreparer;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class HtmlInlineImagePreparerTest extends TestCase
{
    #[TestDox('Inline image preparer rewrites an existing project image source to a CID reference')]
    public function testPreparerRewritesExistingImageSourceToCid(): void
    {
        $projectDir = sys_get_temp_dir() . '/mailqueue-' . uniqid('', true);
        mkdir($projectDir . '/img', 0777, true);
        file_put_contents($projectDir . '/img/logo.png', 'png');

        $preparer = new HtmlInlineImagePreparer('https://example.test', $projectDir);
        $prepared = $preparer->prepare('<p><img src="https://example.test/img/logo.png" alt="logo"></p>');

        self::assertStringContainsString('src="cid:', $prepared->htmlBody);
        self::assertCount(1, $prepared->embeddedImages);

        unlink($projectDir . '/img/logo.png');
        rmdir($projectDir . '/img');
        rmdir($projectDir);
    }

    #[TestDox('Inline image preparer rejects absolute filesystem paths from HTML')]
    public function testPreparerRejectsAbsoluteFilesystemPathFromHtml(): void
    {
        $projectDir = sys_get_temp_dir() . '/mailqueue-' . uniqid('', true);
        mkdir($projectDir, 0777, true);

        $preparer = new HtmlInlineImagePreparer('https://example.test', $projectDir);
        $html = '<p><img src="/etc/passwd" alt="secret"></p>';

        $prepared = $preparer->prepare($html);

        self::assertSame($html, $prepared->htmlBody);
        self::assertCount(0, $prepared->embeddedImages);

        rmdir($projectDir);
    }

    #[TestDox('Inline image preparer rejects traversal outside the configured project root')]
    public function testPreparerRejectsTraversalOutsideProjectRoot(): void
    {
        $projectDir = sys_get_temp_dir() . '/mailqueue-' . uniqid('', true);
        mkdir($projectDir . '/img', 0777, true);
        file_put_contents($projectDir . '/secret.txt', 'secret');

        $preparer = new HtmlInlineImagePreparer('https://example.test', $projectDir);
        $html = '<p><img src="https://example.test/../secret.txt" alt="secret"></p>';

        $prepared = $preparer->prepare($html);

        self::assertSame($html, $prepared->htmlBody);
        self::assertCount(0, $prepared->embeddedImages);

        unlink($projectDir . '/secret.txt');
        rmdir($projectDir . '/img');
        rmdir($projectDir);
    }
}
