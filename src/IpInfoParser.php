<?php

declare(strict_types=1);

namespace Ahmand\CheckHost;

use Ahmand\CheckHost\Exception\InvalidResponseException;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Parses HTML responses returned by Check-Host's /ip-info endpoint.
 *
 * @internal
 */
final class IpInfoParser
{
    private const FIELD_MAP = [
        'ip address' => 'ip',
        'host name' => 'hostname',
        'ip range' => 'ip_range',
        'asn' => 'asn',
        'isp / org' => 'isp',
        'region' => 'region',
        'city' => 'city',
        'time zone' => 'timezone',
        'local time' => 'local_time',
        'postal code' => 'postal_code',
    ];

    /**
     * @return array{
     *     host: string,
     *     ip: ?string,
     *     providers: array<string, array<string, mixed>>,
     *     links: array<string, string>
     * }
     */
    public static function parse(string $html, string $requestedHost, ?int $statusCode = null): array
    {
        if (trim($html) === '') {
            throw new InvalidResponseException(
                'Check-Host ip-info returned an empty response.',
                $html,
                $statusCode
            );
        }

        $dom = self::loadHtml($html);
        $xpath = new DOMXPath($dom);

        $itemNodes = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " ipinfo-item ")]');
        if ($itemNodes === false || $itemNodes->length === 0) {
            if (stripos($html, 'No info found for host') !== false) {
                return [
                    'host' => self::extractHostTitle($xpath, $requestedHost),
                    'ip' => null,
                    'providers' => [],
                    'links' => self::extractLinks($xpath),
                ];
            }

            throw new InvalidResponseException(
                'Unexpected HTML response from Check-Host ip-info endpoint.',
                $html,
                $statusCode
            );
        }

        $providers = [];
        $primaryIp = null;

        foreach ($itemNodes as $item) {
            if (!$item instanceof DOMElement) {
                continue;
            }

            [$providerKey, $providerData] = self::parseProviderItem($item, $xpath, $dom);
            $providers[$providerKey] = $providerData;

            if ($primaryIp === null && isset($providerData['ip']) && is_string($providerData['ip'])) {
                $primaryIp = $providerData['ip'];
            }
        }

        return [
            'host' => self::extractHostTitle($xpath, $requestedHost),
            'ip' => $primaryIp,
            'providers' => $providers,
            'links' => self::extractLinks($xpath),
        ];
    }

    private static function loadHtml(string $html): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $dom = new DOMDocument('1.0', 'UTF-8');
            // Prepend XML UTF-8 declaration only if no encoding hint is present before <head>.
            $payload = stripos($html, 'charset=utf-8') !== false || stripos($html, '<?xml') !== false
                ? $html
                : '<?xml encoding="UTF-8">' . $html;
            $dom->loadHTML($payload, LIBXML_NOWARNING | LIBXML_NOERROR);

            return $dom;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function extractHostTitle(DOMXPath $xpath, string $fallbackHost): string
    {
        $nodes = $xpath->query('//h1//span');
        if ($nodes !== false && $nodes->length > 0) {
            $text = self::normalizeSpace($nodes->item(0)?->textContent ?? '');
            if ($text !== '') {
                return $text;
            }
        }

        return $fallbackHost;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private static function parseProviderItem(DOMElement $item, DOMXPath $xpath, DOMDocument $dom): array
    {
        $rawId = trim($item->getAttribute('id'));
        $providerKey = str_starts_with($rawId, 'ip_info-')
            ? substr($rawId, strlen('ip_info-'))
            : $rawId;

        $headingNode = $xpath->query('.//strong[1]', $item)?->item(0);
        [$providerName, $updated] = self::parseProviderHeading($headingNode?->textContent ?? '');

        if ($providerKey === '') {
            $providerKey = self::toSnakeKey($providerName !== '' ? $providerName : 'provider');
        }

        $record = [
            'name' => $providerName !== '' ? $providerName : $providerKey,
            'updated' => $updated,
        ];

        $rows = $xpath->query('.//table[contains(concat(" ", normalize-space(@class), " "), " ipinfo-table ")]//tr', $item);
        if ($rows !== false) {
            foreach ($rows as $row) {
                $cells = $xpath->query('./td', $row);
                if ($cells === false || $cells->length < 2) {
                    continue;
                }

                $label = self::normalizeSpace($cells->item(0)?->textContent ?? '');
                $valueCell = $cells->item(1);
                if ($label === '' || !$valueCell instanceof DOMNode) {
                    continue;
                }

                self::assignField($record, $label, $valueCell);
            }
        }

        $itemHtml = $dom->saveHTML($item) ?: '';
        $coords = self::extractCoordinates($itemHtml);
        $record['latitude'] = $coords['latitude'];
        $record['longitude'] = $coords['longitude'];
        $record['accuracy_radius'] = $coords['accuracy_radius'];

        return [$providerKey, $record];
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private static function parseProviderHeading(string $rawHeading): array
    {
        $heading = self::normalizeSpace($rawHeading);
        if (preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/', $heading, $matches) === 1) {
            return [trim($matches[1]), trim($matches[2])];
        }

        return [$heading, null];
    }

    /**
     * @param array<string, mixed> $record
     */
    private static function assignField(array &$record, string $label, DOMNode $valueCell): void
    {
        $normalizedLabel = strtolower($label);
        $rawText = self::normalizeSpace($valueCell->textContent ?? '');

        if ($normalizedLabel === 'country') {
            [$country, $countryCode] = self::parseCountry($rawText);
            $record['country'] = $country;
            $record['country_code'] = $countryCode;

            return;
        }

        if ($normalizedLabel === 'ip range') {
            $cleaned = preg_replace('/\s+CIDR$/i', '', $rawText) ?? $rawText;
            $cleaned = trim($cleaned);
            $record['ip_range'] = $cleaned !== '' ? $cleaned : null;

            return;
        }

        $key = self::FIELD_MAP[$normalizedLabel] ?? self::toSnakeKey($normalizedLabel);
        $record[$key] = $rawText !== '' ? $rawText : null;
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private static function parseCountry(string $value): array
    {
        if ($value === '' || $value === '-') {
            return [null, null];
        }

        if (preg_match('/^(.*?)\s*\(([A-Z]{2})\)\s*$/', $value, $matches) === 1) {
            $name = trim($matches[1]);

            return [$name !== '' ? $name : null, $matches[2]];
        }

        return [$value, null];
    }

    /**
     * @return array{latitude: ?float, longitude: ?float, accuracy_radius: ?float}
     */
    private static function extractCoordinates(string $itemHtml): array
    {
        $pattern = '/map_info\.addMap\(\s*"[^"]*"\s*,\s*([^,]+?)\s*,\s*([^,]+?)\s*,\s*([^)]+?)\s*\)/';
        if (preg_match($pattern, $itemHtml, $matches) !== 1) {
            return [
                'latitude' => null,
                'longitude' => null,
                'accuracy_radius' => null,
            ];
        }

        return [
            'latitude' => self::parseJsNumber($matches[1]),
            'longitude' => self::parseJsNumber($matches[2]),
            'accuracy_radius' => self::parseJsNumber($matches[3]),
        ];
    }

    private static function parseJsNumber(string $raw): ?float
    {
        $cleaned = trim($raw, " \t\n\r\0\x0B\"'");
        if ($cleaned === '' || strtolower($cleaned) === 'null' || !is_numeric($cleaned)) {
            return null;
        }

        return (float) $cleaned;
    }

    /**
     * @return array<string, string>
     */
    private static function extractLinks(DOMXPath $xpath): array
    {
        $links = [];
        $anchors = $xpath->query('//div[@id="content2"]//a[@href]');
        if ($anchors === false) {
            return $links;
        }

        foreach ($anchors as $anchor) {
            if (!$anchor instanceof DOMElement) {
                continue;
            }
            $href = trim($anchor->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'javascript:')) {
                continue;
            }

            if (str_contains($href, 'bgp.tools/prefix/')) {
                $links['bgp_tools'] = $href;
            } elseif (str_contains($href, 'bgp.he.net/ip/')) {
                $links['bgp_he'] = $href;
            } elseif (str_contains($href, 'peeringdb.com/')) {
                $links['peeringdb'] = $href;
            } elseif (str_contains($href, 'bgp.tools/dns/')) {
                $links['dns_bgp_tools'] = $href;
            } elseif (str_contains($href, 'bgp.he.net/dns/')) {
                $links['dns_bgp_he'] = $href;
            }
        }

        return $links;
    }

    private static function normalizeSpace(string $value): string
    {
        $replaced = preg_replace('/\s+/u', ' ', str_replace("\xc2\xa0", ' ', $value));

        return trim($replaced ?? $value);
    }

    private static function toSnakeKey(string $label): string
    {
        $snake = preg_replace('/[^a-z0-9]+/i', '_', strtolower($label)) ?? $label;

        return trim($snake, '_');
    }
}
