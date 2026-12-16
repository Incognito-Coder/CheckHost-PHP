<?php

declare(strict_types=1);

namespace Ahmand\CheckHost;

use Ahmand\CheckHost\Exception\InvalidArgumentException;

/**
 * Supported Check-Host diagnostic check types.
 */
enum CheckType: string
{
    case Ping = 'ping';
    case Http = 'http';
    case Tcp = 'tcp';
    case Udp = 'udp';
    case Dns = 'dns';

    /**
     * Returns the API endpoint URL for this check type.
     */
    public function endpoint(): string
    {
        return match ($this) {
            self::Ping => Uri::PING,
            self::Http => Uri::HTTP,
            self::Tcp => Uri::TCP,
            self::Udp => Uri::UDP,
            self::Dns => Uri::DNS,
        };
    }

    /**
     * Parses a check type from an enum instance or string name.
     */
    public static function fromInput(self|string $type): self
    {
        if ($type instanceof self) {
            return $type;
        }

        $normalized = strtolower(trim($type));
        $resolved = self::tryFrom($normalized);
        if ($resolved === null) {
            throw new InvalidArgumentException(sprintf(
                'Unsupported check type "%s". Expected one of: ping, http, tcp, udp, dns.',
                $type
            ));
        }

        return $resolved;
    }
}
