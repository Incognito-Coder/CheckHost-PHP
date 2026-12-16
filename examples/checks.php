<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Ahmand\CheckHost\CheckHost;
use Ahmand\CheckHost\Exception\CheckHostException;

$checkHost = new CheckHost();

try {
    // HTTP check on specific nodes
    $checkHost->http('https://example.com', nodes: ['us1.node.check-host.net', 'de1.node.check-host.net']);
    $httpResult = $checkHost->waitForResult(extended: true);
    echo 'HTTP extended result:' . PHP_EOL;
    echo json_encode($httpResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

    // TCP port check
    $checkHost->tcp('example.com:443', maxNodes: 2);
    echo 'TCP result:' . PHP_EOL;
    echo json_encode($checkHost->waitForResult(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

    // UDP port check
    $checkHost->udp('8.8.8.8:53', maxNodes: 2);
    echo 'UDP result:' . PHP_EOL;
    echo json_encode($checkHost->waitForResult(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

    // DNS lookup check
    $checkHost->dns('example.com', maxNodes: 2);
    echo 'DNS result:' . PHP_EOL;
    echo json_encode($checkHost->waitForResult(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (CheckHostException $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
