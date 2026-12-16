<?php

declare(strict_types=1);

namespace Ahmand\CheckHost\Tests;

use Ahmand\CheckHost\CheckType;
use Ahmand\CheckHost\Exception\InvalidArgumentException;
use Ahmand\CheckHost\Uri;
use PHPUnit\Framework\TestCase;

final class CheckTypeTest extends TestCase
{
    public function testEndpointsMatchUriConstants(): void
    {
        self::assertSame(Uri::PING, CheckType::Ping->endpoint());
        self::assertSame(Uri::HTTP, CheckType::Http->endpoint());
        self::assertSame(Uri::TCP, CheckType::Tcp->endpoint());
        self::assertSame(Uri::UDP, CheckType::Udp->endpoint());
        self::assertSame(Uri::DNS, CheckType::Dns->endpoint());
    }

    public function testFromInputNormalizesStringsAndAcceptsEnum(): void
    {
        self::assertSame(CheckType::Ping, CheckType::fromInput(CheckType::Ping));
        self::assertSame(CheckType::Http, CheckType::fromInput(' HTTP '));
        self::assertSame(CheckType::Udp, CheckType::fromInput('udp'));
    }

    public function testFromInputRejectsUnsupportedType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CheckType::fromInput('mtr');
    }
}
