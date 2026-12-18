<?php

declare(strict_types=1);

namespace Ahmand\CheckHost;

/**
 * Check-Host.net API endpoint constants.
 */
class Uri
{
    public const BASE_URL = 'https://check-host.net';
    public const PING = 'https://check-host.net/check-ping';
    public const HTTP = 'https://check-host.net/check-http';
    public const TCP = 'https://check-host.net/check-tcp';
    public const UDP = 'https://check-host.net/check-udp';
    public const DNS = 'https://check-host.net/check-dns';
    public const RESULT = 'https://check-host.net/check-result';
    public const RESULT_EXTENDED = 'https://check-host.net/check-result-extended';
    public const REPORT = 'https://check-host.net/check-report';
    public const NODES_IPS = 'https://check-host.net/nodes/ips';
    public const NODES_HOSTS = 'https://check-host.net/nodes/hosts';
    public const IP_INFO = 'https://check-host.net/ip-info';
    public const IP_INFO_WHOIS = 'https://check-host.net/ip-info/whois';

    /**
     * @deprecated Use Uri::NODES_IPS and Uri::NODES_HOSTS instead.
     */
    public const NODES = [
        self::NODES_IPS,
        self::NODES_HOSTS,
    ];
}
