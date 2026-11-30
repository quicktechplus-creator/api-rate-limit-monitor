<?php
declare(strict_types=1);

namespace QtpApiMonitor;

/** Pure threshold evaluation - fully unit-testable without a database or network. */
final class Rules
{
    /** @return array<int, array{reason:string, severity:string, message:string}> */
    public static function breaches(array $endpoint, array $probe): array
    {
        $out = [];
        $name = (string)($endpoint['name'] ?? 'Endpoint');

        if (!$probe['success'] && $probe['http_code'] === 0) {
            $out[] = [
                'reason' => 'connection_error',
                'severity' => 'critical',
                'message' => $name . ' could not be reached: ' . ($probe['error'] !== '' ? $probe['error'] : 'unknown transport error'),
            ];
        }

        if ($probe['http_code'] === 429) {
            $detail = $probe['retry_after'] !== null
                ? ' Retry-After: ' . $probe['retry_after'] . 's.'
                : ($probe['rate_reset'] !== null ? ' Limit resets at ' . gmdate('H:i:s', $probe['rate_reset']) . ' UTC.' : '');
            $out[] = [
                'reason' => 'rate_limited',
                'severity' => 'critical',
                'message' => $name . ' returned HTTP 429 (rate limited).' . $detail,
            ];
        } elseif ($probe['http_code'] >= 500 && $probe['http_code'] > 0) {
            $out[] = [
                'reason' => 'server_error',
                'severity' => 'critical',
                'message' => $name . ' returned HTTP ' . $probe['http_code'] . ' from the upstream server.',
            ];
        } elseif ($probe['http_code'] >= 400 && $probe['http_code'] > 0 && $probe['http_code'] !== 429) {
            $out[] = [
                'reason' => 'http_error',
                'severity' => 'warning',
                'message' => $name . ' returned HTTP ' . $probe['http_code'] . '.',
            ];
        }

        $threshold = (int)($endpoint['latency_threshold_ms'] ?? 1500);
        if ($threshold > 0 && $probe['latency_ms'] > $threshold) {
            $out[] = [
                'reason' => 'high_latency',
                'severity' => 'warning',
                'message' => $name . ' responded in ' . $probe['latency_ms'] . 'ms (threshold ' . $threshold . 'ms).',
            ];
        }

        $minRemaining = (int)($endpoint['min_remaining'] ?? 0);
        if ($minRemaining > 0 && $probe['rate_remaining'] !== null && $probe['rate_remaining'] < $minRemaining) {
            $out[] = [
                'reason' => 'low_rate_limit',
                'severity' => 'warning',
                'message' => $name . ' has only ' . $probe['rate_remaining'] . ' of '
                    . ($probe['rate_limit'] ?? '?') . ' requests remaining (threshold ' . $minRemaining . ').',
            ];
        }

        return $out;
    }
}
