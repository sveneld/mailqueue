<?php

declare(strict_types=1);

namespace MailQueue\Tests\Support;

use MailQueue\Support\Scalars;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

class ScalarsTest extends TestCase
{
    #[TestDox('string() casts scalars and falls back for non-scalars')]
    public function testString(): void
    {
        self::assertSame('42', Scalars::string(42));
        self::assertSame('1', Scalars::string(true));
        self::assertSame('', Scalars::string(null));
        self::assertSame('fallback', Scalars::string(['not', 'scalar'], 'fallback'));
    }

    #[TestDox('int() casts scalars and falls back for non-scalars')]
    public function testInt(): void
    {
        self::assertSame(42, Scalars::int('42'));
        self::assertSame(1, Scalars::int(true));
        self::assertSame(0, Scalars::int(null));
        self::assertSame(-1, Scalars::int(['not', 'scalar'], -1));
    }

    #[TestDox('array() passes arrays through and falls back to an empty array otherwise')]
    public function testArray(): void
    {
        self::assertSame(['a' => 1], Scalars::array(['a' => 1]));
        self::assertSame([], Scalars::array('not an array'));
        self::assertSame([], Scalars::array(null));
    }

    #[TestDox('stringMap() keeps only string => string entries')]
    public function testStringMap(): void
    {
        self::assertSame(
            ['a' => '1'],
            Scalars::stringMap(['a' => '1', 'b' => 2, 3 => '4'])
        );
        self::assertSame([], Scalars::stringMap('not an array'));
    }

    #[TestDox('stringKeyedArray() keeps any value but requires string keys')]
    public function testStringKeyedArray(): void
    {
        self::assertSame(
            ['a' => 1, 'b' => ['nested' => true]],
            Scalars::stringKeyedArray(['a' => 1, 'b' => ['nested' => true], 2 => 'dropped'])
        );
        self::assertSame([], Scalars::stringKeyedArray(null));
    }
}
