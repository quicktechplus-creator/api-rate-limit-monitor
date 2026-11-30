<?php
declare(strict_types=1);

/**
 * Thin compatibility facade over src/ classes.
 *
 * The real logic lives in Probe.php, Rules.php, Notifier.php and Monitor.php
 * so it can be unit-tested and reused without this project's HTTP pages.
 */

require_once __DIR__ . '/bootstrap.php';

use QtpApiMonitor\Monitor;
use QtpApiMonitor\Notifier;
use QtpApiMonitor\Probe;
use QtpApiMonitor\Rules;

if (!function_exists('mon_custom_headers')) {
    function mon_custom_headers(?string $json): array
    {
        return Probe::customHeaders($json);
    }
}

if (!function_exists('mon_header_value')) {
    function mon_header_value(array $headers, array $names): ?string
    {
        return Probe::headerValue($headers, $names);
    }
}

if (!function_exists('mon_probe')) {
    function mon_probe(array $endpoint): array
    {
        return Monitor::probe($endpoint);
    }
}

if (!function_exists('mon_breaches')) {
    function mon_breaches(array $endpoint, array $probe): array
    {
        return Rules::breaches($endpoint, $probe);
    }
}

if (!function_exists('mon_log')) {
    function mon_log(string $message): void
    {
        Notifier::log($message);
    }
}

if (!function_exists('mon_post_slack')) {
    function mon_post_slack(string $webhook, string $text): bool
    {
        return Notifier::postSlack($webhook, $text);
    }
}

if (!function_exists('mon_send_email')) {
    function mon_send_email(string $to, string $subject, string $body): bool
    {
        return Notifier::sendEmail($to, $subject, $body);
    }
}

if (!function_exists('mon_in_cooldown')) {
    function mon_in_cooldown(int $endpointId, string $reason): bool
    {
        return Notifier::inCooldown(
            mon_pdo(),
            $endpointId,
            $reason,
            (int)mon_setting('alert_cooldown_minutes', '30')
        );
    }
}

if (!function_exists('mon_raise_alert')) {
    function mon_raise_alert(array $endpoint, int $pingId, array $probe, array $breach): string
    {
        return Notifier::raiseAlert(mon_pdo(), $endpoint, $pingId, $probe, $breach);
    }
}

if (!function_exists('mon_ping_endpoint')) {
    function mon_ping_endpoint(int $endpointId): array
    {
        return Monitor::pingEndpoint(mon_pdo(), $endpointId);
    }
}

if (!function_exists('mon_cleanup')) {
    function mon_cleanup(): void
    {
        Monitor::cleanup(mon_pdo());
    }
}

if (!function_exists('mon_run_cycle')) {
    function mon_run_cycle(bool $force = false, ?int $onlyId = null): array
    {
        return Monitor::runCycle(mon_pdo(), $force, $onlyId);
    }
}
