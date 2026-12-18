# CheckHost PHP

A modern, strictly typed PHP 8.1+ wrapper for the [Check-Host.net](https://check-host.net/about/api) network diagnostics API.

## Features

- Supports all Check-Host diagnostic checks: **Ping**, **HTTP**, **TCP**, **UDP**, and **DNS**
- Supports `max_nodes` and targeting specific `node` identifiers
- Lists active monitoring nodes by IP address (`ips`) or full host metadata (`hosts`)
- Fetches multi-provider IP & geolocation details (`ipInfo()`, `IPInfoCheck()`) from `/ip-info`
- Supports both standard (`/check-result/{id}`) and extended (`/check-result-extended/{id}`) results
- Smart polling (`waitForResult()`) that exits as soon as all nodes finish instead of blocking for a fixed duration
- Typed exception hierarchy (`ApiException`, `RequestException`, `InvalidResponseException`, `MissingRequestIdException`, `InvalidArgumentException`)
- Built-in PSR-4 autoloading and optional Guzzle `ClientInterface` injection
- Backward-compatible raw JSON string methods (`PingCheck()`, `HTTPCheck()`, `TCPCheck()`, `DNSCheck()`, `Nodes()`, `CheckResult()`)

## Requirements

- PHP `^8.1`
- `ext-dom`
- `ext-json`
- `ext-libxml`
- `guzzlehttp/guzzle` `^7.8`

## Installation

```bash
composer require ahmand/check-host
```

## Quick Start

```php
<?php

require_once __DIR__ . '/vendor/autoload.php';

use Ahmand\CheckHost\CheckHost;
use Ahmand\CheckHost\Exception\CheckHostException;

$checkHost = new CheckHost();

try {
    $check = $checkHost->ping('example.com', maxNodes: 3);

    echo 'Request ID: ' . $check['request_id'] . PHP_EOL;
    echo 'Report URL: ' . $checkHost->getReportUrl() . PHP_EOL;

    // Polls until all nodes finish (or timeout is reached)
    $results = $checkHost->waitForResult(timeout: 15.0, pollInterval: 1.0);
    print_r($results);
} catch (CheckHostException $e) {
    echo 'Check-Host error: ' . $e->getMessage() . PHP_EOL;
}
```

## Usage

### Diagnostic Checks

All check methods accept `$host`, optional `$maxNodes`, and optional `$nodes` list, and return the decoded JSON array:

```php
$checkHost->ping('example.com', maxNodes: 3);
$checkHost->http('https://example.com', nodes: ['us1.node.check-host.net', 'ch1.node.check-host.net']);
$checkHost->tcp('smtp://gmail.com', maxNodes: 2);
$checkHost->udp('8.8.8.8:53', maxNodes: 2);
$checkHost->dns('example.com', maxNodes: 3);

// Or dispatch dynamically via CheckType enum or string
use Ahmand\CheckHost\CheckType;
$checkHost->check(CheckType::Tcp, 'example.com:443', maxNodes: 2);
```

### Fetching Results

```php
// Fetch immediately without waiting (may contain null entries for pending nodes)
$partial = $checkHost->getResult();

// Fetch a specific request ID immediately (standard or extended format)
$extended = $checkHost->getResult('806df9', extended: true);

// Wait and poll automatically until all nodes complete or timeout elapses
$final = $checkHost->waitForResult(
    requestId: null,     // Uses the last check's request_id when null
    timeout: 15.0,       // Maximum wait time in seconds
    pollInterval: 1.0,   // Delay between polls in seconds
    initialDelay: 1.0,   // Initial delay before first poll
    extended: false      // Set true for /check-result-extended
);
```

### Listing Available Nodes

```php
use Ahmand\CheckHost\NodeType;

$hosts = $checkHost->getNodes(NodeType::Hosts); // Node hostnames with ASN, IP, and location
$ips = $checkHost->getNodes(NodeType::Ips);     // List of node IP addresses
```

### IP & Geolocation Lookup (`/ip-info`)

```php
$info = $checkHost->ipInfo('mr-alireza.ir');

echo $info['ip'] . PHP_EOL;
echo $info['providers']['dbip']['country'] . PHP_EOL;
echo $info['providers']['dbip']['asn'] . PHP_EOL;
```

### Custom Guzzle Client

```php
use Ahmand\CheckHost\CheckHost;
use GuzzleHttp\Client;

$client = new Client(['timeout' => 10.0]);
$checkHost = new CheckHost($client);
```

### Error Handling

All library exceptions implement `Ahmand\CheckHost\Exception\CheckHostException`:

- `InvalidArgumentException` — empty host, invalid check/node type, non-positive `maxNodes`, invalid timeout/polling values
- `MissingRequestIdException` — calling `getResult()`, `waitForResult()`, `CheckResult()`, or `getReportUrl()` with no request ID
- `ApiException` — API-level errors such as `invalid_url`, `limit_exceeded`, `not_found` (HTTP 404), or HTTP 429
- `RequestException` — Guzzle transport failures or unexpected HTTP 4xx/5xx responses
- `InvalidResponseException` — malformed JSON or unexpected payload structure

### Legacy Raw-JSON API (`v0.x` Compatible)

The original PascalCase methods remain supported and return raw JSON strings:

```php
$checkHost = new \Ahmand\CheckHost\CheckHost(new \GuzzleHttp\Client());
$checkHost->PingCheck('example.com');
echo $checkHost->CheckResult();
```

Available raw-JSON methods: `PingCheck()`, `HTTPCheck()`, `TCPCheck()`, `UDPCheck()`, `DNSCheck()`, `IPInfoCheck()`, `Nodes()`, `CheckResult()`, `CheckResultExtended()`.

## Examples

Runnable example scripts are in [examples/](examples/):

- [examples/basic.php](examples/basic.php)
- [examples/nodes.php](examples/nodes.php)
- [examples/checks.php](examples/checks.php)
- [examples/ip-info.php](examples/ip-info.php)

## Testing

```bash
composer test
```

## License

Released under the [MIT License](LICENSE).
