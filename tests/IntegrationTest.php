<?php
declare(strict_types=1);

use QtpApiMonitor\App;
use QtpApiMonitor\Database;
use QtpApiMonitor\Monitor;
use QtpApiMonitor\Settings;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    mon_skip('SQLite schema, settings, ping and cooldown flow', 'pdo_sqlite is not installed');
    return;
}

mon_test('SQLite schema, settings, ping and cooldown flow', static function (): void {
    $tmp = sys_get_temp_dir() . '/api-monitor-test-' . bin2hex(random_bytes(4));
    mkdir($tmp, 0777, true);
    file_put_contents($tmp . '/config.php', "<?php\nreturn " . var_export([
        'platform' => 'standalone',
        'dsn' => 'sqlite::memory:',
        'user' => '',
        'pass' => '',
        'admin_user' => 'admin',
        'admin_pass' => 'test-only',
        'worker_token' => 'test-token',
        'cooldown_minutes' => 30,
        'retention_days' => 30,
    ], true) . ";\n");

    try {
        App::boot($tmp);
        $pdo = App::pdo();

        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['monitor_endpoints', 'monitor_pings', 'monitor_alerts', 'monitor_settings'] as $table) {
            mon_assert(in_array($table, $tables, true), "Missing table {$table}");
        }
        mon_assert(Database::driver($pdo) === 'sqlite', 'Expected sqlite driver');

        mon_assert(Settings::get($pdo, 'worker_token') === 'test-token', 'Worker token seed failed');
        Settings::set($pdo, 'alert_cooldown_minutes', '30');
        mon_assert(Settings::get($pdo, 'alert_cooldown_minutes') === '30', 'Settings roundtrip failed');

        // An endpoint with no URL fails locally (no network) and exercises the full alert path.
        $pdo->prepare(
            'INSERT INTO monitor_endpoints
                (name, url, headers_json, interval_minutes, timeout_ms, latency_threshold_ms, min_remaining, enabled)
             VALUES (?, ?, NULL, 15, 8000, 1500, 10, 1)'
        )->execute(['Stub endpoint', '']);
        $id = (int)$pdo->lastInsertId();

        $first = Monitor::pingEndpoint($pdo, $id);
        mon_assert($first['ok'] === true, 'Ping should complete even when the probe fails');
        mon_assert($first['status'] === 'critical', 'Expected critical status for a transport failure');
        mon_assert($first['alerts'] === 1, 'Expected one breach alert');

        $pings = (int)$pdo->query('SELECT COUNT(*) FROM monitor_pings')->fetchColumn();
        mon_assert($pings === 1, 'Ping was not persisted');

        $second = Monitor::pingEndpoint($pdo, $id);
        mon_assert($second['delivery'][0] === 'suppressed', 'Repeated breach should be suppressed by cooldown');

        $statuses = $pdo->query('SELECT delivery_status FROM monitor_alerts')->fetchAll(PDO::FETCH_COLUMN);
        mon_assert(in_array('logged', $statuses, true), 'First alert should be logged');
        mon_assert(in_array('suppressed', $statuses, true), 'Second alert should be suppressed');

        Settings::set($pdo, 'log_retention_days', '1');
        Monitor::cleanup($pdo);
        mon_assert((int)$pdo->query('SELECT COUNT(*) FROM monitor_pings')->fetchColumn() === 2, 'Fresh pings were pruned');
    } finally {
        @array_map('unlink', glob($tmp . '/*') ?: []);
        @rmdir($tmp);
    }
});
