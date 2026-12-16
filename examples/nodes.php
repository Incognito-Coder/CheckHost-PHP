<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Ahmand\CheckHost\CheckHost;
use Ahmand\CheckHost\Exception\CheckHostException;
use Ahmand\CheckHost\NodeType;

$checkHost = new CheckHost();

try {
    $ips = $checkHost->getNodes(NodeType::Ips);
    echo 'Node IPs count: ' . count($ips['nodes']) . PHP_EOL;

    $hosts = $checkHost->getNodes(NodeType::Hosts);
    echo 'Node hosts count: ' . count($hosts['nodes']) . PHP_EOL;
} catch (CheckHostException $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
