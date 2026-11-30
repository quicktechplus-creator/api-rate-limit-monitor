<?php
declare(strict_types=1);

namespace QtpApiMonitor;

use PDO;

/** Alert persistence, cooldown deduplication and channel delivery. */
final class Notifier
{
    public static function log(string $message): void
    {
        $dir = dirname(__DIR__) . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = '[' . gmdate('Y-m-d H:i:s') . ' UTC] ' . str_replace(["\r", "\n"], ' ', $message) . PHP_EOL;
        @file_put_contents($dir . '/monitor.log', $line, FILE_APPEND | LOCK_EX);
        error_log('[API Monitor] ' . $message);
    }

    public static function postSlack(string $webhook, string $text): bool
    {
        // Host restriction prevents the webhook setting being used for SSRF.
        if (stripos($webhook, 'https://hooks.slack.com/') !== 0 || !function_exists('curl_init')) {
            return false;
        }

        $ch = curl_init($webhook);
        if ($ch === false) {
            return false;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['text' => $text]),
        ]);
        $response = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $response !== false && $code >= 200 && $code < 300;
    }

    public static function sendEmail(string $to, string $subject, string $body): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !function_exists('mail')) {
            return false;
        }
        $headers = 'From: API Monitor <monitor@localhost>' . "\r\n" . 'Content-Type: text/plain; charset=UTF-8';
        return @mail($to, $subject, $body, $headers);
    }

    public static function inCooldown(PDO $pdo, int $endpointId, string $reason, int $minutes): bool
    {
        if ($minutes <= 0) {
            return false;
        }
        $stmt = $pdo->prepare(
            'SELECT created_at FROM monitor_alerts
             WHERE endpoint_id = ? AND reason = ? AND delivery_status <> \'suppressed\'
             ORDER BY created_at DESC LIMIT 1'
        );
        $stmt->execute([$endpointId, $reason]);
        $last = $stmt->fetchColumn();
        if (!$last) {
            return false;
        }
        return (strtotime((string)$last) ?: 0) > (time() - $minutes * 60);
    }

    /** Record + deliver one breach. Returns sent/partial/logged/suppressed/failed. */
    public static function raiseAlert(PDO $pdo, array $endpoint, int $pingId, array $probe, array $breach): string
    {
        $endpointId = (int)($endpoint['id'] ?? 0);
        $reason = (string)$breach['reason'];
        $severity = (string)$breach['severity'];
        $message = (string)$breach['message'];

        $detail = sprintf(
            '%s | HTTP %s | %dms | rate remaining: %s',
            (string)($endpoint['url'] ?? ''),
            $probe['http_code'] > 0 ? (string)$probe['http_code'] : 'n/a',
            (int)$probe['latency_ms'],
            $probe['rate_remaining'] !== null ? (string)$probe['rate_remaining'] : 'n/a'
        );
        $fullMessage = $message . ' ' . $detail;

        self::log(strtoupper($severity) . ' [' . $reason . '] ' . $fullMessage);

        $cooldown = (int)Settings::get($pdo, 'alert_cooldown_minutes', '30');
        if (self::inCooldown($pdo, $endpointId, $reason, $cooldown)) {
            $stmt = $pdo->prepare(
                'INSERT INTO monitor_alerts
                    (endpoint_id, ping_id, severity, reason, message, channel, delivery_status)
                 VALUES (?, ?, ?, ?, ?, \'none\', \'suppressed\')'
            );
            $stmt->execute([$endpointId, $pingId, $severity, $reason, $fullMessage]);
            return 'suppressed';
        }

        $stmt = $pdo->prepare(
            'INSERT INTO monitor_alerts
                (endpoint_id, ping_id, severity, reason, message, channel, delivery_status)
             VALUES (?, ?, ?, ?, ?, \'pending\', \'pending\')'
        );
        $stmt->execute([$endpointId, $pingId, $severity, $reason, $fullMessage]);
        $alertId = (int)$pdo->lastInsertId();

        $text = ':rotating_light: *API Monitor* [' . strtoupper($severity) . '] ' . $fullMessage;
        $channels = [];
        $failed = [];

        $webhook = trim(Settings::get($pdo, 'slack_webhook_url', ''));
        if ($webhook !== '') {
            $ok = self::postSlack($webhook, $text);
            $channels[] = $ok ? 'slack' : 'slack(failed)';
            if (!$ok) {
                $failed[] = 'slack';
            }
        }

        $email = trim(Settings::get($pdo, 'alert_email', ''));
        if ($email !== '') {
            $ok = self::sendEmail($email, '[API Monitor] ' . strtoupper($severity) . ': ' . $reason, $fullMessage . "\n\n" . $text);
            $channels[] = $ok ? 'email' : 'email(failed)';
            if (!$ok) {
                $failed[] = 'email';
            }
        }

        if ($channels === []) {
            $channel = 'log';
            $status = 'logged';
        } else {
            $channel = implode(',', $channels);
            $status = $failed === [] ? 'sent' : 'partial';
        }

        $update = $pdo->prepare('UPDATE monitor_alerts SET channel = ?, delivery_status = ? WHERE id = ?');
        $update->execute([$channel, $status, $alertId]);

        return $status;
    }
}
