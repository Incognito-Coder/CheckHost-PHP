<?php

declare(strict_types=1);

namespace Ahmand\CheckHost;

use Ahmand\CheckHost\Exception\InvalidArgumentException;

/**
 * Supported Check-Host node listing formats.
 */
enum NodeType: string
{
    case Ips = 'ips';
    case Hosts = 'hosts';

    /**
     * Returns the API endpoint URL for this node listing type.
     */
    public function endpoint(): string
    {
        return match ($this) {
            self::Ips => Uri::NODES_IPS,
            self::Hosts => Uri::NODES_HOSTS,
        };
    }

    /**
     * Parses a node listing type from an enum instance, string alias, or null.
     */
    public static function fromInput(self|string|null $type): self
    {
        if ($type instanceof self) {
            return $type;
        }

        if ($type === null) {
            return self::Hosts;
        }

        return match (strtolower(trim($type))) {
            'ip', 'ips' => self::Ips,
            'host', 'hosts', '' => self::Hosts,
            default => throw new InvalidArgumentException(sprintf(
                'Unsupported node listing type "%s". Expected "ips" ("ip") or "hosts" ("host").',
                $type
            )),
        };
    }
}
