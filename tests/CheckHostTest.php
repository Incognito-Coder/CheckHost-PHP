<?php

declare(strict_types=1);

namespace Ahmand\CheckHost\Tests;

use Ahmand\CheckHost\CheckHost;
use Ahmand\CheckHost\CheckType;
use Ahmand\CheckHost\Exception\ApiException;
use Ahmand\CheckHost\Exception\CheckHostException;
use Ahmand\CheckHost\Exception\InvalidArgumentException;
use Ahmand\CheckHost\Exception\InvalidResponseException;
use Ahmand\CheckHost\Exception\MissingRequestIdException;
use Ahmand\CheckHost\Exception\RequestException;
use Ahmand\CheckHost\NodeType;
use Ahmand\CheckHost\Uri;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CheckHostTest extends TestCase
{
    /**
     * @param list<Response|\Throwable> $queue
     * @param array<int, array<string, mixed>> $history
     * @param list<int> $sleeps
     */
    private function createClient(array $queue, array &$history = [], array &$sleeps = []): CheckHost
    {
        $mock = new MockHandler($queue);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $httpClient = new Client(['handler' => $stack]);

        return new CheckHost(
            $httpClient,
            static function (int $microseconds) use (&$sleeps): void {
                $sleeps[] = $microseconds;
            }
        );
    }

    public function testDefaultConstructorCreatesGuzzleClient(): void
    {
        $checkHost = new CheckHost();

        self::assertInstanceOf(ClientInterface::class, $checkHost->getClient());
        self::assertNull($checkHost->getLastRequestId());
        self::assertNull($checkHost->getLastPermanentLink());
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function checkMethodsProvider(): array
    {
        return [
            'ping' => ['ping', 'example.com', '/check-ping'],
            'http' => ['http', 'https://example.com', '/check-http'],
            'tcp' => ['tcp', 'smtp://gmail.com:25', '/check-tcp'],
            'udp' => ['udp', '8.8.8.8:53', '/check-udp'],
            'dns' => ['dns', 'example.com', '/check-dns'],
        ];
    }

    #[DataProvider('checkMethodsProvider')]
    public function testModernCheckMethodsDispatchCorrectEndpointsAndTrackMetadata(
        string $method,
        string $host,
        string $expectedPath
    ): void {
        $history = [];
        $payload = [
            'ok' => 1,
            'request_id' => 'req_123',
            'permanent_link' => 'https://check-host.net/check-report/req_123',
            'nodes' => [
                'us1.node.check-host.net' => ['us', 'USA', 'Los Angeles', '5.253.30.82', 'AS18978'],
            ],
        ];

        $checkHost = $this->createClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode($payload, JSON_THROW_ON_ERROR)),
        ], $history);

        /** @var array<string, mixed> $result */
        $result = $checkHost->{$method}($host);

        self::assertSame($payload, $result);
        self::assertSame('req_123', $checkHost->getLastRequestId());
        self::assertSame('https://check-host.net/check-report/req_123', $checkHost->getLastPermanentLink());
        self::assertSame('https://check-host.net/check-report/req_123', $checkHost->getReportUrl());
        self::assertSame('https://check-host.net/check-report/custom_99', $checkHost->getReportUrl('custom_99'));

        self::assertCount(1, $history);
        $request = $history[0]['request'];
        self::assertSame('GET', $request->getMethod());
        self::assertSame($expectedPath, $request->getUri()->getPath());
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
    }

    public function testCheckBuildsProperQueryStringWithEncodedHostMaxNodesAndRepeatedNodes(): void
    {
        $history = [];
        $payload = [
            'ok' => 1,
            'request_id' => 'req_query',
            'permanent_link' => 'https://check-host.net/check-report/req_query',
            'nodes' => [],
        ];

        $checkHost = $this->createClient([
            new Response(200, [], json_encode($payload, JSON_THROW_ON_ERROR)),
        ], $history);

        $checkHost->check(
            CheckType::Http,
            ' https://example.com/search?q=hello world&lang=en ',
            3,
            ['us1.node.check-host.net', ' ch1.node.check-host.net ', 'us1.node.check-host.net']
        );

        $query = $history[0]['request']->getUri()->getQuery();
        self::assertSame(
            'host=https%3A%2F%2Fexample.com%2Fsearch%3Fq%3Dhello%20world%26lang%3Den'
            . '&max_nodes=3'
            . '&node=us1.node.check-host.net'
            . '&node=ch1.node.check-host.net',
            $query
        );
    }

    public function testLegacyCheckMethodsReturnRawJsonStringWithoutStreamEofIssues(): void
    {
        $history = [];
        $rawCheckJson = '{"ok":1,"request_id":"806df9","permanent_link":"https://check-host.net/check-report/806df9","nodes":{"us1.node.check-host.net":["us","USA","Los Angeles","5.253.30.82","AS18978"]}}';
        $rawResultJson = '{"us1.node.check-host.net":[[["OK",0.044,"94.242.206.94"]]]}';
        $rawExtendedJson = '{"command":"ping","created":1735030010,"host":"example.com","results":{"us1.node.check-host.net":[[["OK",0.044,"94.242.206.94"]]]}}';

        $checkHost = $this->createClient([
            new Response(200, [], $rawCheckJson),
            new Response(200, [], $rawResultJson),
            new Response(200, [], $rawExtendedJson),
            new Response(200, [], $rawCheckJson),
            new Response(200, [], $rawCheckJson),
            new Response(200, [], $rawCheckJson),
            new Response(200, [], $rawCheckJson),
        ], $history);

        $pingBody = $checkHost->PingCheck('example.com');
        self::assertSame($rawCheckJson, $pingBody);
        self::assertSame($rawResultJson, $checkHost->CheckResult(null, 5.0, 1.0, 0.0));
        self::assertSame($rawExtendedJson, $checkHost->CheckResultExtended(null, 5.0, 1.0, 0.0));

        self::assertSame($rawCheckJson, $checkHost->HTTPCheck('example.com'));
        self::assertSame($rawCheckJson, $checkHost->TCPCheck('example.com:443'));
        self::assertSame($rawCheckJson, $checkHost->UDPCheck('8.8.8.8:53'));
        self::assertSame($rawCheckJson, $checkHost->DNSCheck('example.com'));
    }

    public function testNodesEndpointsForBothModernAndLegacyMethods(): void
    {
        $history = [];
        $ipsRaw = '{"nodes":["217.15.166.168","5.253.30.82"]}';
        $hostsRaw = '{"nodes":{"us1.node.check-host.net":{"asn":"AS18978","ip":"5.253.30.82","location":["us","USA","Los Angeles"]}}}';

        $checkHost = $this->createClient([
            new Response(200, [], $ipsRaw),
            new Response(200, [], $hostsRaw),
            new Response(200, [], $ipsRaw),
            new Response(200, [], $hostsRaw),
        ], $history);

        self::assertSame(['nodes' => ['217.15.166.168', '5.253.30.82']], $checkHost->getNodes(NodeType::Ips));
        self::assertArrayHasKey('us1.node.check-host.net', $checkHost->getNodes()['nodes']);
        self::assertSame($ipsRaw, $checkHost->Nodes('ip'));
        self::assertSame($hostsRaw, $checkHost->Nodes());

        self::assertSame('/nodes/ips', $history[0]['request']->getUri()->getPath());
        self::assertSame('/nodes/hosts', $history[1]['request']->getUri()->getPath());
        self::assertSame('/nodes/ips', $history[2]['request']->getUri()->getPath());
        self::assertSame('/nodes/hosts', $history[3]['request']->getUri()->getPath());
    }

    public function testResultFetchesImmediatelyWithZeroWait(): void
    {
        $history = [];
        $sleeps = [];
        $partial = [
            'us1.node.check-host.net' => [['OK', 0.044, '94.242.206.94']],
            'pt1.node.check-host.net' => null,
        ];

        $checkHost = $this->createClient([
            new Response(200, [], json_encode($partial, JSON_THROW_ON_ERROR)),
        ], $history, $sleeps);

        self::assertSame($partial, $checkHost->getResult('req/with space'));
        self::assertSame([], $sleeps);
        self::assertSame('/check-result/req%2Fwith%20space', $history[0]['request']->getUri()->getPath());
    }

    public function testWaitForResultPollsUntilAllNodesComplete(): void
    {
        $history = [];
        $sleeps = [];

        $checkInit = [
            'ok' => 1,
            'request_id' => '806df9',
            'permanent_link' => 'https://check-host.net/check-report/806df9',
            'nodes' => [
                'us1.node.check-host.net' => ['us'],
                'ch1.node.check-host.net' => ['ch'],
            ],
        ];
        $poll1 = [
            'us1.node.check-host.net' => [[['OK', 0.044, '94.242.206.94']]],
            'ch1.node.check-host.net' => null,
        ];
        $poll2 = [
            'us1.node.check-host.net' => [[['OK', 0.044, '94.242.206.94']]],
            'ch1.node.check-host.net' => [[null]],
        ];

        $checkHost = $this->createClient([
            new Response(200, [], json_encode($checkInit, JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode($poll1, JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode($poll2, JSON_THROW_ON_ERROR)),
        ], $history, $sleeps);

        $checkHost->ping('check-host.net');
        $final = $checkHost->waitForResult(timeout: 10.0, pollInterval: 1.5, initialDelay: 0.5);

        self::assertSame($poll2, $final);
        self::assertSame([500_000, 1_500_000], $sleeps);
        self::assertCount(3, $history);
    }

    public function testWaitForResultStopsAtTimeoutAndReturnsLatestPartialResponse(): void
    {
        $history = [];
        $sleeps = [];
        $pending = [
            'us1.node.check-host.net' => null,
        ];

        $checkHost = $this->createClient([
            new Response(200, [], json_encode($pending, JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode($pending, JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode($pending, JSON_THROW_ON_ERROR)),
        ], $history, $sleeps);

        $result = $checkHost->waitForResult('req_timeout', timeout: 2.5, pollInterval: 1.0, initialDelay: 1.0);

        self::assertSame($pending, $result);
        self::assertSame([1_000_000, 1_000_000, 500_000], $sleeps);
        self::assertCount(3, $history);
    }

    public function testWaitForResultZeroTimeoutMakesSingleImmediatePoll(): void
    {
        $history = [];
        $sleeps = [];
        $pending = ['us1.node.check-host.net' => null];

        $checkHost = $this->createClient([
            new Response(200, [], json_encode($pending, JSON_THROW_ON_ERROR)),
        ], $history, $sleeps);

        $result = $checkHost->waitForResult('req_zero', timeout: 0.0, pollInterval: 1.0, initialDelay: 2.0);

        self::assertSame($pending, $result);
        self::assertSame([], $sleeps);
        self::assertCount(1, $history);
    }

    public function testWaitForResultSupportsExtendedResults(): void
    {
        $sleeps = [];
        $pending = [
            'command' => 'http',
            'created' => 1735030010,
            'host' => 'http://example.com:80',
            'results' => [
                'us1.node.check-host.net' => null,
            ],
        ];
        $complete = [
            'command' => 'http',
            'created' => 1735030010,
            'host' => 'http://example.com:80',
            'results' => [
                'us1.node.check-host.net' => [[1, 0.13, 'OK', '200', '93.184.216.34']],
            ],
        ];

        $history = [];
        $checkHost = $this->createClient([
            new Response(200, [], json_encode($pending, JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode($complete, JSON_THROW_ON_ERROR)),
        ], $history, $sleeps);

        $result = $checkHost->waitForResult('ext_1', timeout: 5.0, pollInterval: 1.0, initialDelay: 0.0, extended: true);

        self::assertSame($complete, $result);
        self::assertSame([1_000_000], $sleeps);
        self::assertSame('/check-result-extended/ext_1', $history[0]['request']->getUri()->getPath());
    }

    public function testIsResultCompleteHelper(): void
    {
        self::assertFalse(CheckHost::isResultComplete(['us1' => null]));
        self::assertTrue(CheckHost::isResultComplete(['us1' => [[null]], 'ch1' => [['OK', 0.01]]]));
        self::assertTrue(CheckHost::isResultComplete([]));
        self::assertFalse(CheckHost::isResultComplete(['results' => ['us1' => null]], true));
        self::assertTrue(CheckHost::isResultComplete(['results' => ['us1' => [['OK']]]], true));
        self::assertFalse(CheckHost::isResultComplete(['command' => 'ping'], true));
    }

    public function testMissingRequestIdThrowsException(): void
    {
        $checkHost = $this->createClient([]);

        $this->expectException(MissingRequestIdException::class);
        $this->expectException(CheckHostException::class);
        $checkHost->CheckResult();
    }

    public function testGetReportUrlWithoutRequestIdThrowsMissingRequestIdException(): void
    {
        $checkHost = $this->createClient([]);

        $this->expectException(MissingRequestIdException::class);
        $checkHost->getReportUrl();
    }

    public function testGetReportUrlBuildsFallbackUrlWhenPermanentLinkOmitted(): void
    {
        $checkHost = $this->createClient([
            new Response(200, [], '{"ok":1,"request_id":"id/with space","nodes":{}}'),
            new Response(200, [], '{"us1.node.check-host.net":[["OK",0.01]]}'),
        ]);

        $checkHost->ping('example.com');
        self::assertNull($checkHost->getLastPermanentLink());
        self::assertSame('https://check-host.net/check-report/id%2Fwith%20space', $checkHost->getReportUrl());
        self::assertSame(['us1.node.check-host.net' => [['OK', 0.01]]], $checkHost->getResult());
    }

    public function testLegacyNodesRejectsInvalidType(): void
    {
        $checkHost = $this->createClient([]);

        $this->expectException(InvalidArgumentException::class);
        $checkHost->Nodes('invalid');
    }

    public function testNonOkWithoutErrorFieldThrowsApiException(): void
    {
        $checkHost = $this->createClient([
            new Response(200, [], '{"ok":0}'),
        ]);

        try {
            $checkHost->ping('example.com');
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame('api_error', $e->getApiError());
            self::assertSame(200, $e->getStatusCode());
        }
    }

    public function testHttp400WithJsonErrorThrowsApiException(): void
    {
        $checkHost = $this->createClient([
            new Response(400, [], '{"error":"bad_parameter"}'),
        ]);

        try {
            $checkHost->ping('example.com');
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame('bad_parameter', $e->getApiError());
            self::assertSame(400, $e->getStatusCode());
        }
    }

    public function testJsonScalarOnHttp200ThrowsInvalidResponseException(): void
    {
        $checkHost = $this->createClient([
            new Response(200, [], 'null'),
        ]);

        $this->expectException(InvalidResponseException::class);
        $checkHost->ping('example.com');
    }

    public function testEmptyExplicitRequestIdThrowsInvalidArgument(): void
    {
        $checkHost = $this->createClient([]);

        $this->expectException(InvalidArgumentException::class);
        $checkHost->getResult('   ');
    }

    public function testValidationErrors(): void
    {
        $checkHost = $this->createClient([]);

        try {
            $checkHost->ping('   ');
            self::fail('Expected InvalidArgumentException for empty host');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('host', strtolower($e->getMessage()));
        }

        try {
            $checkHost->ping('example.com', 0);
            self::fail('Expected InvalidArgumentException for maxNodes < 1');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('maxNodes', $e->getMessage());
        }

        try {
            $checkHost->ping('example.com', null, ['']);
            self::fail('Expected InvalidArgumentException for empty node');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Node', $e->getMessage());
        }

        try {
            /** @phpstan-ignore argument.type */
            $checkHost->ping('example.com', null, [123]);
            self::fail('Expected InvalidArgumentException for non-string node');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('string', $e->getMessage());
        }

        try {
            $checkHost->waitForResult('abc', timeout: -1.0);
            self::fail('Expected InvalidArgumentException for negative timeout');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Timeout', $e->getMessage());
        }

        try {
            $checkHost->waitForResult('abc', timeout: 1.0, pollInterval: 0.0);
            self::fail('Expected InvalidArgumentException for non-positive poll interval');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Poll interval', $e->getMessage());
        }

        try {
            $checkHost->waitForResult('abc', timeout: 1.0, pollInterval: 1.0, initialDelay: -0.5);
            self::fail('Expected InvalidArgumentException for negative initial delay');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Initial delay', $e->getMessage());
        }
    }

    public function testApiErrorJsonThrowsApiException(): void
    {
        $checkHost = $this->createClient([
            new Response(200, [], '{"error":"invalid_url"}'),
        ]);

        try {
            $checkHost->ping('bad$$$host');
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame('invalid_url', $e->getApiError());
            self::assertSame(['error' => 'invalid_url'], $e->getPayload());
            self::assertSame(200, $e->getStatusCode());
            self::assertNull($checkHost->getLastRequestId());
        }
    }

    public function testNonOkJsonThrowsApiException(): void
    {
        $checkHost = $this->createClient([
            new Response(200, [], '{"ok":0,"error":"limit_exceeded"}'),
        ]);

        try {
            $checkHost->http('example.com');
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame('limit_exceeded', $e->getApiError());
            self::assertSame(['ok' => 0, 'error' => 'limit_exceeded'], $e->getPayload());
        }
    }

    public function testHttp404OnResultThrowsNotFoundApiException(): void
    {
        $checkHost = $this->createClient([
            new Response(404, [], '{}'),
        ]);

        try {
            $checkHost->getResult('unknown_id');
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame('not_found', $e->getApiError());
            self::assertSame(404, $e->getStatusCode());
        }
    }

    public function testHttp429ThrowsRateLimitApiException(): void
    {
        $checkHost = $this->createClient([
            new Response(429, [], 'Too Many Requests'),
        ]);

        try {
            $checkHost->ping('example.com');
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame('limit_exceeded', $e->getApiError());
            self::assertSame(429, $e->getStatusCode());
        }
    }

    public function testHttp500ThrowsRequestException(): void
    {
        $checkHost = $this->createClient([
            new Response(502, [], 'Bad Gateway'),
        ]);

        try {
            $checkHost->getNodes();
            self::fail('Expected RequestException');
        } catch (RequestException $e) {
            self::assertSame(502, $e->getStatusCode());
            self::assertSame('Bad Gateway', $e->getResponseBody());
        }
    }

    public function testNetworkExceptionThrowsRequestException(): void
    {
        $checkHost = $this->createClient([
            new ConnectException('Connection timed out', new Request('GET', Uri::PING)),
        ]);

        try {
            $checkHost->ping('example.com');
            self::fail('Expected RequestException');
        } catch (RequestException $e) {
            self::assertNull($e->getStatusCode());
            self::assertInstanceOf(ConnectException::class, $e->getPrevious());
        }
    }

    public function testHtmlOrInvalidJsonOn200ThrowsInvalidResponseException(): void
    {
        $checkHost = $this->createClient([
            new Response(200, [], '<html><body>Unexpected HTML</body></html>'),
        ]);

        try {
            $checkHost->ping('example.com');
            self::fail('Expected InvalidResponseException');
        } catch (InvalidResponseException $e) {
            self::assertSame(200, $e->getStatusCode());
            self::assertStringContainsString('Unexpected HTML', $e->getResponseBody());
        }
    }

    public function testMissingRequestIdInCheckResponseThrowsInvalidResponseException(): void
    {
        $checkHost = $this->createClient([
            new Response(200, [], '{"ok":1,"nodes":{}}'),
        ]);

        $this->expectException(InvalidResponseException::class);
        $checkHost->ping('example.com');
    }

    public function testMissingNodesInNodesResponseThrowsInvalidResponseException(): void
    {
        $checkHost = $this->createClient([
            new Response(200, [], '{"unexpected":true}'),
        ]);

        $this->expectException(InvalidResponseException::class);
        $checkHost->getNodes();
    }

    public function testMissingResultsInExtendedResultResponseThrowsInvalidResponseException(): void
    {
        $checkHost = $this->createClient([
            new Response(200, [], '{"command":"ping"}'),
        ]);

        $this->expectException(InvalidResponseException::class);
        $checkHost->getResult('abc', extended: true);
    }

    public function testIpInfoFetchesAndParsesHtmlAndEncodesJson(): void
    {
        $history = [];
        $html = <<<'HTML'
<!DOCTYPE html>
<html>
<head><meta http-equiv="content-type" content="text/html; charset=utf-8" /></head>
<body>
  <h1>IP and website location: <span>mr-alireza.ir</span></h1>
  <div id="content2">
    <div class="ipinfo-item" id="ip_info-dbip">
      <strong>DB-IP (01.12.2026)</strong>
      <table class="ipinfo-table">
        <tr><td>IP address</td><td><strong>81.12.92.61</strong></td></tr>
        <tr><td>ASN</td><td>206647</td></tr>
        <tr><td>Country</td><td><strong>Iran</strong> (IR)</td></tr>
      </table>
      <script>map_info.addMap("map-dbip", 35.7446, 51.4082, null);</script>
    </div>
  </div>
</body>
</html>
HTML;

        $checkHost = $this->createClient([
            new Response(200, ['Content-Type' => 'text/html'], $html),
            new Response(200, ['Content-Type' => 'text/html'], $html),
        ], $history);

        $info = $checkHost->ipInfo(' mr-alireza.ir ');
        self::assertSame('mr-alireza.ir', $info['host']);
        self::assertSame('81.12.92.61', $info['ip']);
        self::assertSame('206647', $info['providers']['dbip']['asn']);
        self::assertSame('IR', $info['providers']['dbip']['country_code']);
        self::assertSame(35.7446, $info['providers']['dbip']['latitude']);

        $json = $checkHost->IPInfoCheck('mr-alireza.ir');
        self::assertSame($info, json_decode($json, true, 512, JSON_THROW_ON_ERROR));

        self::assertCount(2, $history);
        $request = $history[0]['request'];
        self::assertSame('/ip-info', $request->getUri()->getPath());
        self::assertSame('host=mr-alireza.ir', $request->getUri()->getQuery());
        self::assertSame('text/html,application/xhtml+xml,application/json', $request->getHeaderLine('Accept'));
    }

    public function testIpInfoRejectsEmptyHost(): void
    {
        $checkHost = $this->createClient([]);

        $this->expectException(InvalidArgumentException::class);
        $checkHost->ipInfo('   ');
    }

    public function testIpInfoThrowsApiExceptionOnInvalidUrlJson(): void
    {
        $checkHost = $this->createClient([
            new Response(200, ['Content-Type' => 'application/json'], '{"error":"invalid_url"}'),
        ]);

        try {
            $checkHost->ipInfo('bad$$$host');
            self::fail('Expected ApiException');
        } catch (ApiException $e) {
            self::assertSame('invalid_url', $e->getApiError());
            self::assertSame(200, $e->getStatusCode());
        }
    }

    public function testIpInfoThrowsInvalidResponseOnUnexpectedJson(): void
    {
        $checkHost = $this->createClient([
            new Response(200, ['Content-Type' => 'application/json'], '{"unexpected":true}'),
        ]);

        $this->expectException(InvalidResponseException::class);
        $checkHost->ipInfo('mr-alireza.ir');
    }

    public function testUriDeprecatedNodesConstantMaintainsCompatibility(): void
    {
        self::assertSame(Uri::NODES_IPS, Uri::NODES[0]);
        self::assertSame(Uri::NODES_HOSTS, Uri::NODES[1]);
    }
}
