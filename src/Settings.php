<?php
declare(strict_types=1);

namespace QtpApiMonitor;

use PDO;

/** Runtime settings stored in the database; config.php/env values seed the defaults. */
final class Settings
{
    public static function get(PDO $pdo, string $key, string $fallback = ''): string
    {
        try {
            $stmt = $pdo->prepare('SELECT setting_value FROM monitor_settings WHERE setting_key = ?');
            $stmt->execute([$key]);
            $value = $stmt->fetchColumn();
            return $value === false ? $fallback : (string)$value;
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    public static function set(PDO $pdo, string $key, string $value): void
    {
        $sql = Database::driver($pdo) === 'sqlite'
            ? 'INSERT INTO monitor_settings (setting_key, setting_value) VALUES (?, ?)
               ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value'
            : 'INSERT INTO monitor_settings (setting_key, setting_value) VALUES (?, ?)
               ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$key, $value]);
    }

    public static function seed(PDO $pdo, Config $config): void
    {
        $defaults = [
            'slack_webhook_url'      => (string)$config->get('slack_webhook_url', ''),
            'alert_email'            => (string)$config->get('alert_email', ''),
            'alert_cooldown_minutes' => (string)(int)$config->get('cooldown_minutes', 30),
            'log_retention_days'     => (string)(int)$config->get('retention_days', 30),
            'worker_token'           => (string)$config->get('worker_token', '') ?: bin2hex(random_bytes(16)),
            'demo_seeded'            => '0',
        ];

        $insertSql = Database::driver($pdo) === 'sqlite'
            ? 'INSERT OR IGNORE INTO monitor_settings (setting_key, setting_value) VALUES (?, ?)'
            : 'INSERT IGNORE INTO monitor_settings (setting_key, setting_value) VALUES (?, ?)';

        $stmt = $pdo->prepare($insertSql);
        foreach ($defaults as $key => $value) {
            $stmt->execute([$key, $value]);
        }

        // One working public demo target so a fresh clone is immediately useful.
        $flag = self::get($pdo, 'demo_seeded', '0');
        if ($flag !== '1') {
            $insert = $pdo->prepare(
                'INSERT INTO monitor_endpoints
                    (name, url, headers_json, interval_minutes, timeout_ms,
                     latency_threshold_ms, min_remaining, enabled)
                 VALUES (?, ?, ?, 15, 8000, 1500, 10, 1)'
            );
            $insert->execute([
                'GitHub API (demo)',
                'https://api.github.com/rate_limit',
                json_encode(['User-Agent: API-Rate-Limit-Monitor/1.0']),
            ]);
            self::set($pdo, 'demo_seeded', '1');
        }
    }
}
