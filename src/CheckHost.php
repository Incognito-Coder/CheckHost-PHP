<?php

declare(strict_types=1);

namespace Ahmand\CheckHost;

use Ahmand\CheckHost\Exception\ApiException;
use Ahmand\CheckHost\Exception\InvalidArgumentException;
use Ahmand\CheckHost\Exception\InvalidResponseException;
use Ahmand\CheckHost\Exception\MissingRequestIdException;
use Ahmand\CheckHost\Exception\RequestException;
use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Query;

/**
 * Client wrapper for the Check-Host.net diagnostic API.
 */
class CheckHost
{
    private ClientInterface $client;
    private ?string $request_id = null;
    private ?string $permanent_link = null;
    private ?Closure $sleeper;

    /**
     * @param ClientInterface|null        $client  Optional Guzzle client instance (created automatically if omitted).
     * @param (callable(int): void)|null  $sleeper Optional sleep callback accepting microseconds (defaults to usleep).
     */
    public function __construct(?ClientInterface $client = null, ?callable $sleeper = null)
    {
        $this->client = $client ?? new Client([
            'timeout' => 30.0,
            'connect_timeout' => 10.0,
        ]);
        $this->sleeper = $sleeper !== null ? Closure::fromCallable($sleeper) : null;
    }

    public function getClient(): ClientInterface
    {
        return $this->client;
    }

    public function getLastRequestId(): ?string
    {
        return $this->request_id;
    }

    public function getLastPermanentLink(): ?string
    {
        return $this->permanent_link;
    }

    /**
     * Returns the web report URL for the given or last initiated request ID.
     */
    public function getReportUrl(?string $requestId = null): string
    {
        if ($requestId === null && $this->permanent_link !== null) {
            return $this->permanent_link;
        }

        $resolvedId = $this->resolveRequestId($requestId);

        return Uri::REPORT . '/' . rawurlencode($resolvedId);
    }

    /**
     * Starts a diagnostic check and returns the decoded JSON payload.
     *
     * @param list<string> $nodes Optional node hostnames (e.g. ["us1.node.check-host.net"]).
     *
     * @return array<string, mixed>
     */
    public function check(CheckType|string $type, string $host, ?int $maxNodes = null, array $nodes = []): array
    {
        $checkType = CheckType::fromInput($type);

        return $this->executeCheck($checkType, $host, $maxNodes, $nodes)['data'];
    }

    /**
     * Starts an ICMP ping check and returns the decoded JSON payload.
     *
     * @param list<string> $nodes
     *
     * @return array<string, mixed>
     */
    public function ping(string $host, ?int $maxNodes = null, array $nodes = []): array
    {
        return $this->check(CheckType::Ping, $host, $maxNodes, $nodes);
    }

    /**
     * Starts an HTTP availability check and returns the decoded JSON payload.
     *
     * @param list<string> $nodes
     *
     * @return array<string, mixed>
     */
    public function http(string $host, ?int $maxNodes = null, array $nodes = []): array
    {
        return $this->check(CheckType::Http, $host, $maxNodes, $nodes);
    }

    /**
     * Starts a TCP connection check and returns the decoded JSON payload.
     *
     * @param list<string> $nodes
     *
     * @return array<string, mixed>
     */
    public function tcp(string $host, ?int $maxNodes = null, array $nodes = []): array
    {
        return $this->check(CheckType::Tcp, $host, $maxNodes, $nodes);
    }

    /**
     * Starts a UDP port check and returns the decoded JSON payload.
     *
     * @param list<string> $nodes
     *
     * @return array<string, mixed>
     */
    public function udp(string $host, ?int $maxNodes = null, array $nodes = []): array
    {
        return $this->check(CheckType::Udp, $host, $maxNodes, $nodes);
    }

    /**
     * Starts a DNS resolution check and returns the decoded JSON payload.
     *
     * @param list<string> $nodes
     *
     * @return array<string, mixed>
     */
    public function dns(string $host, ?int $maxNodes = null, array $nodes = []): array
    {
        return $this->check(CheckType::Dns, $host, $maxNodes, $nodes);
    }

    /**
     * Fetches IP and geolocation details for a host or IP address from Check-Host's ip-info page.
     *
     * @return array{
     *     host: string,
     *     ip: ?string,
     *     providers: array<string, array<string, mixed>>,
     *     links: array<string, string>
     * }
     */
    public function ipInfo(string $host): array
    {
        $normalizedHost = $this->normalizeHost($host);
        $response = $this->sendGetRequest(
            Uri::IP_INFO,
            ['host' => $normalizedHost],
            'text/html,application/xhtml+xml,application/json'
        );

        if ($response['json'] !== null) {
            throw new InvalidResponseException(
                'Unexpected JSON payload received from Check-Host ip-info endpoint.',
                $response['body'],
                $response['statusCode']
            );
        }

        return IpInfoParser::parse($response['body'], $normalizedHost, $response['statusCode']);
    }

    /**
     * Lists available Check-Host nodes by IP addresses or host metadata.
     *
     * @return array<string, mixed>
     */
    public function getNodes(NodeType|string $type = NodeType::Hosts): array
    {
        $nodeType = NodeType::fromInput($type);

        return $this->fetchNodes($nodeType)['data'];
    }

    /**
     * Fetches the current check result immediately without waiting or polling.
     *
     * @return array<string, mixed>
     */
    public function getResult(?string $requestId = null, bool $extended = false): array
    {
        $resolvedId = $this->resolveRequestId($requestId);

        return $this->fetchResult($resolvedId, $extended)['data'];
    }

    /**
     * Polls until all checking nodes finish or the timeout is reached, returning the decoded payload.
     *
     * @return array<string, mixed>
     */
    public function waitForResult(
        ?string $requestId = null,
        float $timeout = 15.0,
        float $pollInterval = 1.0,
        float $initialDelay = 1.0,
        bool $extended = false
    ): array {
        return $this->waitForResultWithRaw(
            $requestId,
            $timeout,
            $pollInterval,
            $initialDelay,
            $extended
        )['data'];
    }

    /**
     * Returns true when no checking node in the result payload is still pending (null).
     *
     * @param array<string, mixed> $result
     */
    public static function isResultComplete(array $result, bool $extended = false): bool
    {
        $nodeResults = $extended ? ($result['results'] ?? null) : $result;
        if (!is_array($nodeResults)) {
            return false;
        }

        foreach ($nodeResults as $nodeResult) {
            if ($nodeResult === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Starts a ping check and returns the raw JSON response body.
     *
     * @param list<string> $nodes
     */
    public function PingCheck(string $host, ?int $maxNodes = null, array $nodes = []): string
    {
        return $this->executeCheck(CheckType::Ping, $host, $maxNodes, $nodes)['body'];
    }

    /**
     * Starts an HTTP check and returns the raw JSON response body.
     *
     * @param list<string> $nodes
     */
    public function HTTPCheck(string $host, ?int $maxNodes = null, array $nodes = []): string
    {
        return $this->executeCheck(CheckType::Http, $host, $maxNodes, $nodes)['body'];
    }

    /**
     * Starts a TCP check and returns the raw JSON response body.
     *
     * @param list<string> $nodes
     */
    public function TCPCheck(string $host, ?int $maxNodes = null, array $nodes = []): string
    {
        return $this->executeCheck(CheckType::Tcp, $host, $maxNodes, $nodes)['body'];
    }

    /**
     * Starts a UDP check and returns the raw JSON response body.
     *
     * @param list<string> $nodes
     */
    public function UDPCheck(string $host, ?int $maxNodes = null, array $nodes = []): string
    {
        return $this->executeCheck(CheckType::Udp, $host, $maxNodes, $nodes)['body'];
    }

    /**
     * Starts a DNS check and returns the raw JSON response body.
     *
     * @param list<string> $nodes
     */
    public function DNSCheck(string $host, ?int $maxNodes = null, array $nodes = []): string
    {
        return $this->executeCheck(CheckType::Dns, $host, $maxNodes, $nodes)['body'];
    }

    /**
     * Fetches IP and geolocation details and returns them encoded as a JSON string.
     */
    public function IPInfoCheck(string $host): string
    {
        return json_encode($this->ipInfo($host), JSON_THROW_ON_ERROR);
    }

    /**
     * Lists available Check-Host nodes and returns the raw JSON response body.
     */
    public function Nodes(?string $type = null): string
    {
        return $this->fetchNodes(NodeType::fromInput($type))['body'];
    }

    /**
     * Polls for check results (up to $timeout seconds) and returns the raw JSON response body.
     */
    public function CheckResult(
        ?string $requestId = null,
        float $timeout = 10.0,
        float $pollInterval = 1.0,
        float $initialDelay = 1.0
    ): string {
        return $this->waitForResultWithRaw(
            $requestId,
            $timeout,
            $pollInterval,
            $initialDelay,
            false
        )['body'];
    }

    /**
     * Polls for extended check results (up to $timeout seconds) and returns the raw JSON response body.
     */
    public function CheckResultExtended(
        ?string $requestId = null,
        float $timeout = 10.0,
        float $pollInterval = 1.0,
        float $initialDelay = 1.0
    ): string {
        return $this->waitForResultWithRaw(
            $requestId,
            $timeout,
            $pollInterval,
            $initialDelay,
            true
        )['body'];
    }

    /**
     * @param list<string> $nodes
     *
     * @return array{body: string, data: array<string, mixed>}
     */
    private function executeCheck(CheckType $type, string $host, ?int $maxNodes, array $nodes): array
    {
        $normalizedHost = $this->normalizeHost($host);

        if ($maxNodes !== null && $maxNodes < 1) {
            throw new InvalidArgumentException('maxNodes must be at least 1.');
        }

        $normalizedNodes = [];
        foreach ($nodes as $node) {
            if (!is_string($node)) {
                throw new InvalidArgumentException('Each node identifier must be a non-empty string.');
            }
            $trimmedNode = trim($node);
            if ($trimmedNode === '') {
                throw new InvalidArgumentException('Node identifier cannot be empty.');
            }
            $normalizedNodes[] = $trimmedNode;
        }
        $normalizedNodes = array_values(array_unique($normalizedNodes));

        $query = ['host' => $normalizedHost];
        if ($maxNodes !== null) {
            $query['max_nodes'] = $maxNodes;
        }
        if ($normalizedNodes !== []) {
            $query['node'] = $normalizedNodes;
        }

        $response = $this->requestJson($type->endpoint(), $query);
        $data = $response['data'];

        if (!isset($data['request_id']) || !is_string($data['request_id']) || $data['request_id'] === '') {
            throw new InvalidResponseException(
                'Check-Host API response did not include a valid request_id.',
                $response['body']
            );
        }

        $this->request_id = $data['request_id'];
        $this->permanent_link = isset($data['permanent_link']) && is_string($data['permanent_link'])
            ? $data['permanent_link']
            : null;

        return $response;
    }

    /**
     * @return array{body: string, data: array<string, mixed>}
     */
    private function fetchNodes(NodeType $type): array
    {
        $response = $this->requestJson($type->endpoint());
        if (!isset($response['data']['nodes']) || !is_array($response['data']['nodes'])) {
            throw new InvalidResponseException(
                'Check-Host API nodes response did not include a valid "nodes" field.',
                $response['body']
            );
        }

        return $response;
    }

    /**
     * @return array{body: string, data: array<string, mixed>}
     */
    private function fetchResult(string $requestId, bool $extended): array
    {
        $baseUri = $extended ? Uri::RESULT_EXTENDED : Uri::RESULT;
        $response = $this->requestJson($baseUri . '/' . rawurlencode($requestId), [], true);

        if ($extended && (!isset($response['data']['results']) || !is_array($response['data']['results']))) {
            throw new InvalidResponseException(
                'Check-Host extended result response did not include a valid "results" field.',
                $response['body']
            );
        }

        return $response;
    }

    /**
     * @return array{body: string, data: array<string, mixed>}
     */
    private function waitForResultWithRaw(
        ?string $requestId,
        float $timeout,
        float $pollInterval,
        float $initialDelay,
        bool $extended
    ): array {
        if ($timeout < 0.0) {
            throw new InvalidArgumentException('Timeout cannot be negative.');
        }
        if ($pollInterval <= 0.0) {
            throw new InvalidArgumentException('Poll interval must be greater than zero.');
        }
        if ($initialDelay < 0.0) {
            throw new InvalidArgumentException('Initial delay cannot be negative.');
        }

        $resolvedId = $this->resolveRequestId($requestId);
        $startNs = hrtime(true);
        $simulatedElapsed = 0.0;

        if ($initialDelay > 0.0 && $timeout > 0.0) {
            $delay = min($initialDelay, $timeout);
            $this->pause($delay);
            $simulatedElapsed += $delay;
        }

        while (true) {
            $response = $this->fetchResult($resolvedId, $extended);
            if (self::isResultComplete($response['data'], $extended)) {
                return $response;
            }

            $wallElapsed = (hrtime(true) - $startNs) / 1_000_000_000;
            $elapsed = max($simulatedElapsed, $wallElapsed);
            $remaining = $timeout - $elapsed;

            if ($remaining <= 1e-6) {
                return $response;
            }

            $sleepFor = min($pollInterval, $remaining);
            $this->pause($sleepFor);
            $simulatedElapsed += $sleepFor;
        }
    }

    private function resolveRequestId(?string $requestId): string
    {
        if ($requestId !== null) {
            $trimmed = trim($requestId);
            if ($trimmed === '') {
                throw new InvalidArgumentException('Request ID cannot be empty.');
            }

            return $trimmed;
        }

        if ($this->request_id === null || $this->request_id === '') {
            throw new MissingRequestIdException(
                'No request ID is available. Run a check first or pass a request ID explicitly.'
            );
        }

        return $this->request_id;
    }

    private function pause(float $seconds): void
    {
        if ($seconds <= 0.0) {
            return;
        }

        $microseconds = (int) round($seconds * 1_000_000);
        if ($microseconds <= 0) {
            return;
        }

        if ($this->sleeper !== null) {
            ($this->sleeper)($microseconds);

            return;
        }

        usleep($microseconds);
    }

    private function normalizeHost(string $host): string
    {
        $normalized = trim($host);
        if ($normalized === '') {
            throw new InvalidArgumentException('Target host cannot be empty.');
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array{body: string, data: array<string, mixed>}
     */
    private function requestJson(string $url, array $query = [], bool $isResultLookup = false): array
    {
        $response = $this->sendGetRequest($url, $query, 'application/json', $isResultLookup);

        if ($response['json'] === null) {
            throw new InvalidResponseException(
                sprintf('Expected JSON object from Check-Host API, got invalid payload (HTTP %d).', $response['statusCode']),
                $response['body'],
                $response['statusCode']
            );
        }

        return [
            'body' => $response['body'],
            'data' => $response['json'],
        ];
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array{statusCode: int, body: string, json: ?array<string, mixed>}
     */
    private function sendGetRequest(
        string $url,
        array $query,
        string $acceptHeader,
        bool $isResultLookup = false
    ): array {
        $options = [
            'headers' => [
                'Accept' => $acceptHeader,
            ],
        ];

        if ($query !== []) {
            $options['query'] = Query::build($query);
        }

        try {
            $response = $this->client->request('GET', $url, $options);
        } catch (BadResponseException $e) {
            $response = $e->getResponse();
        } catch (GuzzleException $e) {
            throw new RequestException(
                sprintf('HTTP request to "%s" failed: %s', $url, $e->getMessage()),
                null,
                null,
                $e
            );
        }

        $statusCode = $response->getStatusCode();
        $body = (string) $response->getBody();

        $decoded = json_decode($body, true);
        $isValidJsonArray = json_last_error() === JSON_ERROR_NONE && is_array($decoded);

        if ($statusCode >= 400) {
            if ($isValidJsonArray && isset($decoded['error']) && $decoded['error'] !== '' && $decoded['error'] !== null) {
                $errorCode = is_scalar($decoded['error']) ? (string) $decoded['error'] : 'api_error';
                throw new ApiException(
                    sprintf('Check-Host API error (%s) with HTTP %d.', $errorCode, $statusCode),
                    $errorCode,
                    $decoded,
                    $statusCode
                );
            }

            if ($statusCode === 404 && $isResultLookup) {
                throw new ApiException(
                    'Check request was not found (HTTP 404).',
                    'not_found',
                    $isValidJsonArray ? $decoded : [],
                    404
                );
            }

            if ($statusCode === 429) {
                throw new ApiException(
                    'Check-Host API rate limit exceeded (HTTP 429).',
                    'limit_exceeded',
                    $isValidJsonArray ? $decoded : [],
                    429
                );
            }

            throw new RequestException(
                sprintf('Check-Host API returned HTTP %d.', $statusCode),
                $statusCode,
                $body
            );
        }

        if ($isValidJsonArray) {
            if (isset($decoded['error']) && $decoded['error'] !== '' && $decoded['error'] !== null) {
                $errorCode = is_scalar($decoded['error']) ? (string) $decoded['error'] : 'api_error';
                throw new ApiException(
                    sprintf('Check-Host API error: %s.', $errorCode),
                    $errorCode,
                    $decoded,
                    $statusCode
                );
            }

            if (array_key_exists('ok', $decoded) && (int) $decoded['ok'] !== 1) {
                throw new ApiException(
                    'Check-Host API returned a non-ok response.',
                    'api_error',
                    $decoded,
                    $statusCode
                );
            }
        }

        return [
            'statusCode' => $statusCode,
            'body' => $body,
            'json' => $isValidJsonArray ? $decoded : null,
        ];
    }
}
