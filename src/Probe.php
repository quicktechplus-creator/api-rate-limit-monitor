<?php
declare(strict_types=1);

namespace QtpApiMonitor;

/** HTTP probing and response-header parsing. No host-app dependencies. */
final class Probe
{
    /** Accept ["Name: Value"] or {"Name": "Value"}; strip CRLF injection attempts. */
    public static function customHeaders(?string $json): array
    {
        if ($json === null || trim($json) === '') {
            return [];
        }

        $data = json_decode($json, true);
        if (!is_array($data) || $data === []) {
            return [];
        }

        $lines = [];
        $isList = array_keys($data) === range(0, count($data) - 1);
        foreach ($data as $key => $value) {
            if ($isList && is_string($value)) {
                $lines[] = $value;
            } elseif (!$isList && is_scalar($value)) {
                $lines[] = $key . ': ' . (string)$value;
            }
        }

        $clean = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, ':') === false || strpbrk($line, "\r\n") !== false) {
                continue;
            }
            $clean[] = $line;
        }
        return $clean;
    }

    public static function parseHeaders(array $lines): array
    {
        $headers = [];
        foreach ($lines as $line) {
            if (strpos($line, ':') === false) {
                continue;
            }
            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower(trim($name))] = trim($value);
        }
        return $headers;
    }

    public static function headerValue(array $headers, array $names): ?string
    {
        foreach ($names as $name) {
            if (isset($headers[$name]) && $headers[$name] !== '') {
                return (string)$headers[$name];
            }
        }
        return null;
    }

    /** Perform one request and return timing/rate-limit metadata (never the body). */
    public static function run(array $endpoint): array
    {
        $result = [
            'success'        => false,
            'http_code'      => 0,
            'latency_ms'     => 0,
            'rate_limit'     => null,
            'rate_remaining' => null,
            'rate_reset'     => null,
            'retry_after'    => null,
            'error'          => '',
        ];

        $url = (string)($endpoint['url'] ?? '');
        if ($url === '') {
            $result['error'] = 'Endpoint has no URL configured';
            return $result;
        }
        if (!function_exists('curl_init')) {
            $result['error'] = 'cURL extension is not available in this PHP runtime';
            return $result;
        }

        $timeout = max(500, min(60000, (int)($endpoint['timeout_ms'] ?? 8000)));
        $rawHeaders = [];

        $ch = curl_init($url);
        if ($ch === false) {
            $result['error'] = 'Unable to initialise cURL';
            return $result;
        }

        $options = [
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_FOLLOWLOCATION    => true,
            CURLOPT_MAXREDIRS         => 3,
            CURLOPT_TIMEOUT_MS        => $timeout,
            CURLOPT_CONNECTTIMEOUT_MS => min($timeout, 5000),
            CURLOPT_SSL_VERIFYPEER    => true,
            CURLOPT_SSL_VERIFYHOST    => 2,
            CURLOPT_USERAGENT         => 'API-Rate-Limit-Monitor/1.0',
            CURLOPT_HEADERFUNCTION    => static function ($handle, string $line) use (&$rawHeaders): int {
                $rawHeaders[] = $line;
                return strlen($line);
            },
        ];

        $custom = self::customHeaders($endpoint['headers_json'] ?? null);
        if ($custom !== []) {
            $options[CURLOPT_HTTPHEADER] = $custom;
        }
        curl_setopt_array($ch, $options);

        $start = microtime(true);
        $body = curl_exec($ch);
        $result['latency_ms'] = (int)round((microtime(true) - $start) * 1000);
        $result['http_code'] = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        unset($body); // payloads are intentionally discarded

        if ($curlError !== '') {
            $result['error'] = substr($curlError, 0, 480);
            return $result;
        }

        $headers = self::parseHeaders($rawHeaders);
        $limitRaw = self::headerValue($headers, ['x-ratelimit-limit', 'ratelimit-limit']);
        $remainRaw = self::headerValue($headers, ['x-ratelimit-remaining', 'ratelimit-remaining']);
        $resetRaw = self::headerValue($headers, ['x-ratelimit-reset', 'ratelimit-reset']);
        $retryRaw = self::headerValue($headers, ['retry-after']);

        $result['rate_limit'] = is_numeric($limitRaw) ? (int)$limitRaw : null;
        $result['rate_remaining'] = is_numeric($remainRaw) ? (int)$remainRaw : null;
        $result['rate_reset'] = is_numeric($resetRaw) ? (int)$resetRaw : null;
        $result['retry_after'] = is_numeric($retryRaw) ? (int)$retryRaw : null;
        $result['success'] = $result['http_code'] > 0 && $result['http_code'] < 400;

        return $result;
    }
}
