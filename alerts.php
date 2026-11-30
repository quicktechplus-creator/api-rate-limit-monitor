<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
mon_require_login();

$pdo = mon_pdo();

$reasonFilter = (string)($_GET['reason'] ?? '');
$statusFilter = (string)($_GET['status'] ?? '');

$validReasons = ['rate_limited', 'low_rate_limit', 'high_latency', 'connection_error', 'server_error', 'http_error'];
$validStatuses = ['sent', 'logged', 'partial', 'suppressed', 'failed'];

$where = [];
$params = [];
if (in_array($reasonFilter, $validReasons, true)) {
    $where[] = 'a.reason = ?';
    $params[] = $reasonFilter;
}
if (in_array($statusFilter, $validStatuses, true)) {
    $where[] = 'a.delivery_status = ?';
    $params[] = $statusFilter;
}
$sql = "
    SELECT a.*, e.name AS endpoint_name
    FROM monitor_alerts a LEFT JOIN monitor_endpoints e ON e.id = a.endpoint_id
";
if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY a.id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$alerts = $stmt->fetchAll(PDO::FETCH_ASSOC);

$countsStmt = $pdo->prepare("
    SELECT severity, COUNT(*) AS total FROM monitor_alerts
    WHERE created_at >= ? GROUP BY severity
");
$countsStmt->execute([date('Y-m-d H:i:s', time() - 86400)]);
$counts = $countsStmt->fetchAll(PDO::FETCH_KEY_PAIR);

$logFile = __DIR__ . '/logs/monitor.log';
$logLines = is_file($logFile) ? (@file($logFile, FILE_IGNORE_NEW_LINES) ?: []) : [];
$logLines = array_slice($logLines, -120);
$logLines = array_reverse($logLines);

mon_render_header('API Monitor - Alert History');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alert History | API Monitor</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
<div class="mon-wrap">

    <div class="mon-page-head">
        <div>
            <h1><i class="fas fa-bell" style="color:#f9ab00"></i> Alert history</h1>
            <p>Every threshold breach, delivery outcome and worker event in one place.</p>
        </div>
        <a href="index.php" class="mon-btn"><i class="fas fa-arrow-left"></i> Dashboard</a>
    </div>

    <nav class="mon-tabs">
        <a href="index.php"><i class="fas fa-gauge-high"></i> Dashboard</a>
        <a href="endpoints.php"><i class="fas fa-plug"></i> Endpoints</a>
        <a href="alerts.php" class="active"><i class="fas fa-bell"></i> Alert History</a>
        <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
    </nav>

    <div class="mon-grid mon-grid-4" style="margin-bottom:18px">
        <div class="mon-stat">
            <div class="mon-stat-icon" style="background:#ea4335"><i class="fas fa-radiation"></i></div>
            <div><strong><?= (int)($counts['critical'] ?? 0) ?></strong><span>Critical / 24h</span></div>
        </div>
        <div class="mon-stat">
            <div class="mon-stat-icon" style="background:#fbbc04"><i class="fas fa-triangle-exclamation"></i></div>
            <div><strong><?= (int)($counts['warning'] ?? 0) ?></strong><span>Warnings / 24h</span></div>
        </div>
        <div class="mon-stat">
            <div class="mon-stat-icon" style="background:#1a73e8"><i class="fas fa-envelope"></i></div>
            <div><strong><?= count($alerts) ?></strong><span>Records shown</span></div>
        </div>
        <div class="mon-stat">
            <div class="mon-stat-icon" style="background:#34a853"><i class="fas fa-file-lines"></i></div>
            <div><strong><?= count($logLines) ?></strong><span>Log lines</span></div>
        </div>
    </div>

    <div class="mon-card">
        <h2><i class="fas fa-filter" style="color:#1a73e8"></i> Filter</h2>
        <form method="get" class="mon-form-grid">
            <div class="mon-field">
                <label for="reason">Reason</label>
                <select id="reason" name="reason">
                    <option value="">All reasons</option>
                    <?php foreach ($validReasons as $reason): ?>
                        <option value="<?= mon_h($reason) ?>" <?= $reasonFilter === $reason ? 'selected' : '' ?>><?= mon_h(str_replace('_', ' ', $reason)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mon-field">
                <label for="status">Delivery status</label>
                <select id="status" name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($validStatuses as $status): ?>
                        <option value="<?= mon_h($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= mon_h(ucfirst($status)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mon-field" style="justify-content:flex-end">
                <button class="mon-btn mon-btn-primary" type="submit"><i class="fas fa-search"></i> Apply</button>
            </div>
        </form>
    </div>

    <div class="mon-card">
        <h2><i class="fas fa-list" style="color:#1a73e8"></i> Breach log <span class="mon-sub">Most recent first</span></h2>
        <div class="mon-table-wrap">
            <table class="mon-table">
                <thead>
                    <tr><th>Time</th><th>Severity</th><th>Endpoint / Reason</th><th>Message</th><th>Delivery</th></tr>
                </thead>
                <tbody>
                <?php if ($alerts === []): ?>
                    <tr><td colspan="5" class="mon-muted">No alerts match this filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($alerts as $alert): ?>
                        <tr>
                            <td class="mon-muted"><?= mon_h($alert['created_at']) ?></td>
                            <td><span class="mon-badge mon-<?= $alert['severity'] === 'critical' ? 'critical' : 'warning' ?>"><?= mon_h($alert['severity']) ?></span></td>
                            <td>
                                <strong><?= mon_h($alert['endpoint_name'] ?: 'System') ?></strong><br>
                                <span class="mon-muted mon-mono"><?= mon_h($alert['reason']) ?></span>
                            </td>
                            <td class="mon-muted" style="max-width:420px"><?= mon_h($alert['message']) ?></td>
                            <td>
                                <span class="mon-badge mon-<?= in_array($alert['delivery_status'], ['sent', 'logged'], true) ? 'ok' : ($alert['delivery_status'] === 'suppressed' ? 'neutral' : 'warning') ?>">
                                    <?= mon_h($alert['delivery_status']) ?>
                                </span>
                                <div class="mon-muted" style="margin-top:4px"><?= mon_h($alert['channel']) ?></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="mon-card">
        <h2><i class="fas fa-terminal" style="color:#34a853"></i> Worker / notification log</h2>
        <div class="mon-log"><?= $logLines === [] ? 'No log entries yet. Run the worker to create one.' : mon_h(implode("\n", $logLines)) ?></div>
        <p class="mon-muted" style="margin:10px 0 0">Raw file: <span class="mon-mono"><?= mon_h(__DIR__ . '/logs/monitor.log') ?></span></p>
    </div>
</div>

<?php mon_render_footer(); ?>
</body>
</html>
