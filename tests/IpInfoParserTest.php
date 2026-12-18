<?php

declare(strict_types=1);

namespace Ahmand\CheckHost\Tests;

use Ahmand\CheckHost\Exception\InvalidResponseException;
use Ahmand\CheckHost\IpInfoParser;
use PHPUnit\Framework\TestCase;

final class IpInfoParserTest extends TestCase
{
    public function testParsesMultiProviderIpInfoHtml(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
  <meta http-equiv="content-type" content="text/html; charset=utf-8" />
</head>
<body>
  <h1>IP and website location: <div><span>mr-alireza.ir</span></div></h1>
  <div id="content2">
    <div class="ipinfo-item mb-3" id="ip_info-dbip">
      <div><strong><a href="#ip_info-dbip">DB-IP (01.12.2026)</a></strong></div>
      <table class="ipinfo-table">
        <tr><td>IP address</td><td><strong>81.12.92.61</strong></td></tr>
        <tr><td>Host name</td><td>81.12.92.61</td></tr>
        <tr><td>IP range</td><td>81.12.92.0-81.12.92.255 <a href="/subnet-calculator?host=81.12.92.0-81.12.92.255">CIDR</a></td></tr>
        <tr><td>ASN</td><td>206647</td></tr>
        <tr><td>ISP / Org</td><td>Arsan Technology Development Co Ltd (Irvm)</td></tr>
        <tr><td>Country</td><td><img src="/images/flags2/ir.svg" /> <strong>Iran</strong> (IR)</td></tr>
        <tr><td>Region</td><td>Tehran</td></tr>
        <tr><td>City</td><td>Tehran (District 6)</td></tr>
        <tr><td>Time zone</td><td>Asia/Tehran, GMT+0330</td></tr>
        <tr><td>Local time</td><td>16:22 (+0330) 2026.12.18</td></tr>
        <tr><td>Postal Code</td><td> </td></tr>
      </table>
      <script>
        map_info.addMap("map-dbip", 35.7446, 51.4082, null);
      </script>
    </div>

    <div class="ipinfo-item mb-3" id="ip_info-ip2location">
      <div><strong><a href="#ip_info-ip2location">IP2Location (04.12.2026)</a></strong></div>
      <table class="ipinfo-table">
        <tr><td>IP address</td><td><strong>81.12.92.61</strong></td></tr>
        <tr><td>Country</td><td><strong>Iran (Islamic Republic of)</strong> (IR)</td></tr>
        <tr><td>City</td><td>São Paulo</td></tr>
      </table>
      <script>
        map_info.addMap("map-ip2location", "35.69424", "-122.085", 1000);
      </script>
    </div>

    <div class="ipinfo-item mb-3" id="ip_info-ipinfoio">
      <div><strong><a href="#ip_info-ipinfoio">IPInfo.io (16.12.2026)</a></strong></div>
      <table class="ipinfo-table">
        <tr><td>IP address</td><td><strong>81.12.92.61</strong></td></tr>
        <tr><td>Org type</td><td>Hosting</td></tr>
        <tr><td>Org abuse score</td><td>0 (Very Low)</td></tr>
      </table>
      <script>
        map_info.addMap("map-ipinfoio", null, null, null);
      </script>
    </div>

    <div>
      <a href="https://bgp.tools/prefix/81.12.92.61">BGP.tools</a>
      <a href="https://bgp.he.net/ip/81.12.92.61">HE.net</a>
      <a href="https://www.peeringdb.com/search/v2?q=AS206647">PeeringDB</a>
      <a href="https://bgp.tools/dns/mr-alireza.ir">BGP.tools</a>
      <a href="https://bgp.he.net/dns/mr-alireza.ir">HE.net</a>
    </div>
  </div>
</body>
</html>
HTML;

        $parsed = IpInfoParser::parse($html, 'mr-alireza.ir', 200);

        self::assertSame('mr-alireza.ir', $parsed['host']);
        self::assertSame('81.12.92.61', $parsed['ip']);
        self::assertCount(3, $parsed['providers']);

        $dbip = $parsed['providers']['dbip'];
        self::assertSame('DB-IP', $dbip['name']);
        self::assertSame('01.12.2026', $dbip['updated']);
        self::assertSame('81.12.92.61', $dbip['ip']);
        self::assertSame('81.12.92.0-81.12.92.255', $dbip['ip_range']);
        self::assertSame('206647', $dbip['asn']);
        self::assertSame('Iran', $dbip['country']);
        self::assertSame('IR', $dbip['country_code']);
        self::assertSame('Tehran', $dbip['region']);
        self::assertSame('Tehran (District 6)', $dbip['city']);
        self::assertNull($dbip['postal_code']);
        self::assertSame(35.7446, $dbip['latitude']);
        self::assertSame(51.4082, $dbip['longitude']);
        self::assertNull($dbip['accuracy_radius']);

        $ip2 = $parsed['providers']['ip2location'];
        self::assertSame('Iran (Islamic Republic of)', $ip2['country']);
        self::assertSame('IR', $ip2['country_code']);
        self::assertSame('São Paulo', $ip2['city']);
        self::assertSame(35.69424, $ip2['latitude']);
        self::assertSame(-122.085, $ip2['longitude']);
        self::assertSame(1000.0, $ip2['accuracy_radius']);

        $ipinfo = $parsed['providers']['ipinfoio'];
        self::assertSame('Hosting', $ipinfo['org_type']);
        self::assertSame('0 (Very Low)', $ipinfo['org_abuse_score']);
        self::assertNull($ipinfo['latitude']);
        self::assertNull($ipinfo['longitude']);

        self::assertSame([
            'bgp_tools' => 'https://bgp.tools/prefix/81.12.92.61',
            'bgp_he' => 'https://bgp.he.net/ip/81.12.92.61',
            'peeringdb' => 'https://www.peeringdb.com/search/v2?q=AS206647',
            'dns_bgp_tools' => 'https://bgp.tools/dns/mr-alireza.ir',
            'dns_bgp_he' => 'https://bgp.he.net/dns/mr-alireza.ir',
        ], $parsed['links']);
    }

    public function testParsesNoInfoFoundPageGracefully(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html>
<body>
  <h1>IP and website location: <div><span>missing.invalid</span></div></h1>
  <div id="content2">
    <p>No info found for host "missing.invalid"</p>
    <a href="https://bgp.tools/dns/missing.invalid">BGP.tools</a>
  </div>
</body>
</html>
HTML;

        $parsed = IpInfoParser::parse($html, 'missing.invalid', 200);

        self::assertSame('missing.invalid', $parsed['host']);
        self::assertNull($parsed['ip']);
        self::assertSame([], $parsed['providers']);
        self::assertSame(['dns_bgp_tools' => 'https://bgp.tools/dns/missing.invalid'], $parsed['links']);
    }

    public function testEmptyHtmlThrowsInvalidResponseException(): void
    {
        $this->expectException(InvalidResponseException::class);
        IpInfoParser::parse('   ', 'example.com', 200);
    }

    public function testUnexpectedHtmlThrowsInvalidResponseException(): void
    {
        $this->expectException(InvalidResponseException::class);
        IpInfoParser::parse('<html><body><p>194.0.213.105</p></body></html>', 'example.com', 200);
    }
}
