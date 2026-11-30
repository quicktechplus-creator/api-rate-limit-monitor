<?php
declare(strict_types=1);

namespace QtpApiMonitor;

use PDO;

/** Orchestrates probing, persistence, evaluation and notification. */
final class Monitor
{
    public static function probe(array $endpoint): array
    {
        return Probe::run($endpoint);
    }

    /** Probe, persist and evaluate one endpoint. */
    public static function pingEndpoint(PDO $pdo, int $endpointId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM monitor_endpoints WHERE id = ?');
        $stmt->execute([$endpointId]);
        $endpoint = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$endpoint) {
            return ['ok' => false, 'error' => 'Endpoint not found', 'alerts' => 0];
        }

        $probe = Probe::run($endpoint);
        $now = date('Y-m-d H:i:s'); // portable across MySQL and SQLite

        $insert = $pdo->prepare(
            'INSERT INTO monitor_pings
                (endpoint_id, checked_at, http_code, latency_ms, success,
                 rate_limit, rate_remaining, rate_reset, retry_after, error_message)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            $endpointId,
            $now,
            $probe['http_code'] ?: null,
            $probe['latency_ms'],
            $probe['success'] ? 1 : 0,
            $probe['rate_limit'],
            $probe['rate_remaining'],
            $probe['rate_reset'],
            $probe['retry_after'],
            $probe['error'] !== '' ? $probe['error'] : null,
        ]);
        $pingId = (int)$pdo->lastInsertId();

        $breaches = Rules::breaches($endpoint, $probe);
        $delivery = [];
        foreach ($breaches as $breach) {
            $delivery[] = Notifier::raiseAlert($pdo, $endpoint, $pingId, $probe, $breach);
        }

        $code = (int)$probe['http_code'];
        $status = $breaches === [] ? 'ok'
            : ($code === 0 || $code === 429 || $code >= 500 ? 'critical' : 'warning');

        $update = $pdo->prepare(
            'UPDATE monitor_endpoints
             SET last_ping_at = ?, last_status = ?, last_latency_ms = ?, last_http_code = ?
             WHERE id = ?'
        );
        $update->execute([$now, $status, $probe['latency_ms'], $code ?: null, $endpointId]);

        return [
            'ok' => true,
            'ping_id' => $pingId,
            'status' => $status,
            'latency' => $probe['latency_ms'],
            'http_code' => $code,
            'remaining' => $probe['rate_remaining'],
            'alerts' => count($breaches),
            'delivery' => $delivery,
        ];
    }

    public static function cleanup(PDO $pdo): void
    {
        $days = max(1, (int)Settings::get($pdo, 'log_retention_days', '30'));
        $cutoff = date('Y-m-d H:i:s', time() - $days * 86400);
        $pdo->prepare('DELETE FROM monitor_pings WHERE checked_at < ?')->execute([$cutoff]);
        $pdo->prepare('DELETE FROM monitor_alerts WHERE created_at < ?')->execute([$cutoff]);
    }

    /** Scheduled-job entry point. Intervals are honoured so frequent cron calls are safe. */
    public static function runCycle(PDO $pdo, bool $force = false, ?int $onlyId = null): array
    {
        $summary = ['checked' => 0, 'alerts' => 0, 'failures' => 0, 'at' => gmdate('c')];

        if ($onlyId !== null) {
            $stmt = $pdo->prepare('SELECT id FROM monitor_endpoints WHERE id = ? AND enabled = 1');
            $stmt->execute([$onlyId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $result = $pdo->query('SELECT id, interval_minutes, last_ping_at FROM monitor_endpoints WHERE enabled = 1');
            $rows = $result === false ? [] : $result->fetchAll(PDO::FETCH_ASSOC);
        }

        foreach ($rows as $row) {
            $id = (int)$row['id'];
            if (!$force && $onlyId === null && !empty($row['last_ping_at'])) {
                $interval = max(1, (int)($row['interval_minutes'] ?? 15));
                if ((strtotime((string)$row['last_ping_at']) ?: 0) > time() - $interval * 60) {
                    continue;
                }
            }

            try {
                $result = self::pingEndpoint($pdo, $id);
                $summary['checked']++;
                $summary['alerts'] += (int)($result['alerts'] ?? 0);
                if (empty($result['ok'])) {
                    $summary['failures']++;
                }
            } catch (\Throwable $e) {
                $summary['failures']++;
                Notifier::log('Worker error on endpoint #' . $id . ': ' . $e->getMessage());
            }
        }

        try {
            self::cleanup($pdo);
        } catch (\Throwable $e) {
            Notifier::log('Cleanup error: ' . $e->getMessage());
        }

        Notifier::log('Cycle complete: ' . json_encode($summary));
        return $summary;
    }
}
