<?php
declare(strict_types=1);

use QtpApiMonitor\Rules;

$endpoint = [
    'id' => 1,
    'name' => 'Example API',
    'latency_threshold_ms' => 1500,
    'min_remaining' => 10,
];

mon_test('HTTP 429 raises a critical rate_limited breach with Retry-After', static function () use ($endpoint): void {
    $breaches = Rules::breaches($endpoint, [
        'success' => false, 'http_code' => 429, 'latency_ms' => 120,
        'rate_limit' => 60, 'rate_remaining' => 2, 'rate_reset' => 0, 'retry_after' => 45, 'error' => '',
    ]);
    mon_assert(count($breaches) >= 1, 'Expected at least one breach');
    mon_assert($breaches[0]['reason'] === 'rate_limited', 'Expected rate_limited reason');
    mon_assert($breaches[0]['severity'] === 'critical', 'Expected critical severity');
    mon_assert(strpos($breaches[0]['message'], '45s') !== false, 'Retry-After was not included');
});

mon_test('Transport failure raises connection_error and 5xx raises server_error', static function () use ($endpoint): void {
    $connection = Rules::breaches($endpoint, [
        'success' => false, 'http_code' => 0, 'latency_ms' => 0,
        'rate_limit' => null, 'rate_remaining' => null, 'rate_reset' => null, 'retry_after' => null,
        'error' => 'Could not resolve host',
    ]);
    mon_assert($connection[0]['reason'] === 'connection_error', 'Expected connection_error');

    $server = Rules::breaches($endpoint, [
        'success' => false, 'http_code' => 503, 'latency_ms' => 100,
        'rate_limit' => null, 'rate_remaining' => null, 'rate_reset' => null, 'retry_after' => null, 'error' => '',
    ]);
    mon_assert($server[0]['reason'] === 'server_error', 'Expected server_error');
});

mon_test('Latency and low remaining thresholds produce warnings', static function () use ($endpoint): void {
    $breaches = Rules::breaches($endpoint, [
        'success' => true, 'http_code' => 200, 'latency_ms' => 2000,
        'rate_limit' => 60, 'rate_remaining' => 4, 'rate_reset' => 0, 'retry_after' => null, 'error' => '',
    ]);
    $reasons = array_column($breaches, 'reason');
    mon_assert(in_array('high_latency', $reasons, true), 'Missing high_latency');
    mon_assert(in_array('low_rate_limit', $reasons, true), 'Missing low_rate_limit');
    foreach ($breaches as $breach) {
        mon_assert($breach['severity'] === 'warning', 'Expected warning severity');
    }
});

mon_test('Healthy response produces no breaches', static function () use ($endpoint): void {
    $breaches = Rules::breaches($endpoint, [
        'success' => true, 'http_code' => 200, 'latency_ms' => 90,
        'rate_limit' => 60, 'rate_remaining' => 55, 'rate_reset' => 0, 'retry_after' => null, 'error' => '',
    ]);
    mon_assert($breaches === [], 'Expected no breaches');
});
