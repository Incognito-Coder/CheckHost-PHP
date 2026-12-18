<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Ahmand\CheckHost\CheckHost;
use Ahmand\CheckHost\Exception\CheckHostException;

$checkHost = new CheckHost();

try {
    $info = $checkHost->ipInfo('mr-alireza.ir');

    echo 'Host: ' . $info['host'] . PHP_EOL;
    echo 'IP: ' . ($info['ip'] ?? 'unresolved') . PHP_EOL;
    echo json_encode($info, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (CheckHostException $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
