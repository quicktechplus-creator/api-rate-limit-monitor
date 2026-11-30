<?php
declare(strict_types=1);

use QtpApiMonitor\Probe;

mon_test('Custom headers accept list and map JSON formats', static function (): void {
    mon_assert(
        Probe::customHeaders('["User-Agent: API-Rate-Limit-Monitor/1.0"]') === ['User-Agent: API-Rate-Limit-Monitor/1.0'],
        'List format was not parsed'
    );
    mon_assert(
        Probe::customHeaders('{"Authorization": "Bearer abc"}') === ['Authorization: Bearer abc'],
        'Map format was not parsed'
    );
});

mon_test('Custom headers reject CRLF injection attempts', static function (): void {
    $headers = Probe::customHeaders('["User-Agent: X\\r\\nX-Evil: 1"]');
    mon_assert($headers === [], 'Injected header was not rejected');
});

mon_test('Response headers are parsed case-insensitively', static function (): void {
    $headers = Probe::parseHeaders(["HTTP/2 200\r\n", "X-RateLimit-Remaining: 42\r\n", "Retry-After: 10\r\n"]);
    mon_assert(Probe::headerValue($headers, ['x-ratelimit-remaining']) === '42', 'Rate limit header not found');
    mon_assert(Probe::headerValue($headers, ['retry-after']) === '10', 'Retry-After header not found');
    mon_assert(Probe::headerValue($headers, ['missing']) === null, 'Missing header should be null');
});

mon_test('Probe fails safely without cURL or with an empty URL', static function (): void {
    $result = Probe::run(['url' => '']);
    mon_assert($result['success'] === false, 'Empty URL should fail');
    mon_assert($result['error'] !== '', 'Expected an error message');
});
