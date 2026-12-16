<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Ahmand\CheckHost\CheckHost;
use Ahmand\CheckHost\Exception\CheckHostException;

$checkHost = new CheckHost();

try {
    $check = $checkHost->ping('example.com', maxNodes: 3);
    echo 'Request ID: ' . $check['request_id'] . PHP_EOL;
    echo 'Report URL: ' . $checkHost->getReportUrl() . PHP_EOL;

    $results = $checkHost->waitForResult(timeout: 15.0, pollInterval: 1.0);
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (CheckHostException $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
