<?php

declare(strict_types=1);

namespace Ahmand\CheckHost\Tests;

use Ahmand\CheckHost\Exception\InvalidArgumentException;
use Ahmand\CheckHost\NodeType;
use Ahmand\CheckHost\Uri;
use PHPUnit\Framework\TestCase;

final class NodeTypeTest extends TestCase
{
    public function testEndpointsMatchUriConstants(): void
    {
        self::assertSame(Uri::NODES_IPS, NodeType::Ips->endpoint());
        self::assertSame(Uri::NODES_HOSTS, NodeType::Hosts->endpoint());
    }

    public function testFromInputHandlesAliasesAndNull(): void
    {
        self::assertSame(NodeType::Ips, NodeType::fromInput(NodeType::Ips));
        self::assertSame(NodeType::Ips, NodeType::fromInput('ip'));
        self::assertSame(NodeType::Ips, NodeType::fromInput(' IPS '));
        self::assertSame(NodeType::Hosts, NodeType::fromInput(null));
        self::assertSame(NodeType::Hosts, NodeType::fromInput(''));
        self::assertSame(NodeType::Hosts, NodeType::fromInput('host'));
        self::assertSame(NodeType::Hosts, NodeType::fromInput('HOSTS'));
    }

    public function testFromInputRejectsInvalidValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        NodeType::fromInput('asn');
    }
}
