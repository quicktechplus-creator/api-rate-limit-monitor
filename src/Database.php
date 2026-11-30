<?php
declare(strict_types=1);

namespace QtpApiMonitor;

use PDO;

/** Owns the project's schema. MySQL is the production target; SQLite keeps tests/demos portable. */
final class Database
{
    public static function driver(PDO $pdo): string
    {
        return strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    }

    public static function ensureSchema(PDO $pdo): void
    {
        foreach (self::statements(self::driver($pdo)) as $sql) {
            $pdo->exec($sql);
        }
    }

    /** @return string[] */
    public static function statements(string $driver): array
    {
        if ($driver === 'sqlite') {
            return [
                'CREATE TABLE IF NOT EXISTS monitor_endpoints (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    name VARCHAR(120) NOT NULL,
                    url VARCHAR(500) NOT NULL,
                    headers_json TEXT NULL,
                    interval_minutes INTEGER NOT NULL DEFAULT 15,
                    timeout_ms INTEGER NOT NULL DEFAULT 8000,
                    latency_threshold_ms INTEGER NOT NULL DEFAULT 1500,
                    min_remaining INTEGER NOT NULL DEFAULT 10,
                    enabled INTEGER NOT NULL DEFAULT 1,
                    last_ping_at DATETIME NULL,
                    last_status VARCHAR(20) NULL,
                    last_latency_ms INTEGER NULL,
                    last_http_code INTEGER NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                )',
                'CREATE INDEX IF NOT EXISTS idx_monitor_endpoints_due ON monitor_endpoints (enabled, last_ping_at)',
                'CREATE TABLE IF NOT EXISTS monitor_pings (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    endpoint_id INTEGER NOT NULL,
                    checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    http_code INTEGER NULL,
                    latency_ms INTEGER NULL,
                    success INTEGER NOT NULL DEFAULT 0,
                    rate_limit INTEGER NULL,
                    rate_remaining INTEGER NULL,
                    rate_reset INTEGER NULL,
                    retry_after INTEGER NULL,
                    error_message VARCHAR(500) NULL
                )',
                'CREATE INDEX IF NOT EXISTS idx_monitor_pings_endpoint_time ON monitor_pings (endpoint_id, checked_at)',
                'CREATE TABLE IF NOT EXISTS monitor_alerts (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    endpoint_id INTEGER NULL,
                    ping_id INTEGER NULL,
                    severity VARCHAR(20) NOT NULL DEFAULT "warning",
                    reason VARCHAR(60) NOT NULL,
                    message TEXT NOT NULL,
                    channel VARCHAR(60) NOT NULL DEFAULT "log",
                    delivery_status VARCHAR(20) NOT NULL DEFAULT "logged",
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                )',
                'CREATE INDEX IF NOT EXISTS idx_monitor_alerts_recent ON monitor_alerts (created_at)',
                'CREATE INDEX IF NOT EXISTS idx_monitor_alerts_cooldown ON monitor_alerts (endpoint_id, reason, created_at)',
                'CREATE TABLE IF NOT EXISTS monitor_settings (
                    setting_key VARCHAR(60) PRIMARY KEY,
                    setting_value TEXT NULL
                )',
            ];
        }

        // MySQL / MariaDB
        return [
            'CREATE TABLE IF NOT EXISTS monitor_endpoints (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                url VARCHAR(500) NOT NULL,
                headers_json TEXT NULL,
                interval_minutes INT UNSIGNED NOT NULL DEFAULT 15,
                timeout_ms INT UNSIGNED NOT NULL DEFAULT 8000,
                latency_threshold_ms INT UNSIGNED NOT NULL DEFAULT 1500,
                min_remaining INT UNSIGNED NOT NULL DEFAULT 10,
                enabled TINYINT(1) NOT NULL DEFAULT 1,
                last_ping_at DATETIME NULL DEFAULT NULL,
                last_status VARCHAR(20) NULL DEFAULT NULL,
                last_latency_ms INT UNSIGNED NULL DEFAULT NULL,
                last_http_code INT NULL DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_monitor_endpoints_due (enabled, last_ping_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS monitor_pings (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                endpoint_id INT UNSIGNED NOT NULL,
                checked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                http_code INT NULL DEFAULT NULL,
                latency_ms INT UNSIGNED NULL DEFAULT NULL,
                success TINYINT(1) NOT NULL DEFAULT 0,
                rate_limit INT NULL DEFAULT NULL,
                rate_remaining INT NULL DEFAULT NULL,
                rate_reset INT NULL DEFAULT NULL,
                retry_after INT NULL DEFAULT NULL,
                error_message VARCHAR(500) NULL DEFAULT NULL,
                KEY idx_monitor_pings_endpoint_time (endpoint_id, checked_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS monitor_alerts (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                endpoint_id INT UNSIGNED NULL DEFAULT NULL,
                ping_id BIGINT UNSIGNED NULL DEFAULT NULL,
                severity VARCHAR(20) NOT NULL DEFAULT "warning",
                reason VARCHAR(60) NOT NULL,
                message TEXT NOT NULL,
                channel VARCHAR(60) NOT NULL DEFAULT "log",
                delivery_status VARCHAR(20) NOT NULL DEFAULT "logged",
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_monitor_alerts_recent (created_at),
                KEY idx_monitor_alerts_cooldown (endpoint_id, reason, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS monitor_settings (
                setting_key VARCHAR(60) NOT NULL PRIMARY KEY,
                setting_value TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ];
    }
}
