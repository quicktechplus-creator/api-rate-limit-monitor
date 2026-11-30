<?php
declare(strict_types=1);

/**
 * Scheduled worker. Runs from cron / Task Scheduler over CLI, or from an HTTP
 * heartbeat with the secret worker token. Both paths share mon_run_cycle().
 *
 *   php worker.php
 *   php worker.php --force --endpoint=1
 *   curl "https://example.com/monitor/worker.php?token=<worker-token>"
 */

require_once __DIR__ . '/lib.php';

$isCli = PHP_SAPI === 'cli';
$force = false;
$onlyId = null;
$quiet = false;

if ($isCli) {
    foreach ($argv ?? [] as $arg) {
        if ($arg === '--force') {
            $force = true;
        } elseif ($arg === '--quiet') {
            $quiet = true;
        } elseif (preg_match('/^--(?:endpoint|ping)=(\d+)$/', $arg, $matches)) {
            $onlyId = (int)$matches[1];
        }
    }
} else {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    $token = (string)($_GET['token'] ?? '');
    $expected = mon_setting('worker_token', '');
    if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Invalid worker token']);
        exit;
    }

    if (isset($_GET['force']) && (string)$_GET['force'] === '1') {
        $force = true;
    }
    if (isset($_GET['endpoint']) && ctype_digit((string)$_GET['endpoint'])) {
        $onlyId = (int)$_GET['endpoint'];
    }
}

try {
    $summary = mon_run_cycle($force, $onlyId);
} catch (Throwable $e) {
    mon_log('Fatal worker error: ' . $e->getMessage());
    $summary = ['checked' => 0, 'alerts' => 0, 'failures' => 1, 'at' => gmdate('c'), 'error' => $e->getMessage()];
}

if ($isCli) {
    if (!$quiet) {
        echo '[API Monitor] ' . gmdate('Y-m-d H:i:s') . ' ' . json_encode($summary) . PHP_EOL;
    }
    exit(empty($summary['error']) ? 0 : 1);
}

echo json_encode(['success' => empty($summary['error'])] + $summary);
