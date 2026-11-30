<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
mon_require_login();

$pdo = mon_pdo();
$selectedId = (int)($_GET['endpoint_id'] ?? 0);

$endpoints = $pdo->query("SELECT * FROM monitor_endpoints ORDER BY enabled DESC, id ASC")
    ->fetchAll(PDO::FETCH_ASSOC);

// Headline numbers for the last 24 hours (portable across MySQL and SQLite).
$since24 = date('Y-m-d H:i:s', time() - 86400);
$dayStmt = $pdo->prepare("
    SELECT COUNT(*) AS pings, COALESCE(SUM(success),0) AS ok, AVG(latency_ms) AS avg_ms
    FROM monitor_pings WHERE checked_at >= ?
");
$dayStmt->execute([$since24]);
$day = $dayStmt->fetch(PDO::FETCH_ASSOC) ?: ['pings' => 0, 'ok' => 0, 'avg_ms' => 0];

$alertStmt = $pdo->prepare("
    SELECT COUNT(*) FROM monitor_alerts
    WHERE created_at >= ? AND delivery_status <> 'suppressed'
");
$alertStmt->execute([$since24]);
$alertCount = (int)$alertStmt->fetchColumn();

$issueCount = (int)$pdo->query("
    SELECT COUNT(*) FROM monitor_endpoints
    WHERE enabled = 1 AND last_status IS NOT NULL AND last_status <> 'ok'
")->fetchColumn();

$uptime = ((int)$day['pings']) > 0
    ? round(((int)$day['ok'] / (int)$day['pings']) * 100, 1)
    : 0.0;

// Chart data: most recent pings, oldest first.
$chartLimit = 40;
$chartRows = [];
if ($selectedId > 0) {
    $stmt = $pdo->prepare("SELECT checked_at, latency_ms, success, http_code FROM monitor_pings WHERE endpoint_id = ? ORDER BY id DESC LIMIT {$chartLimit}");
    $stmt->execute([$selectedId]);
    $chartRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $chartRows = $pdo->query("SELECT checked_at, latency_ms, success, http_code FROM monitor_pings ORDER BY id DESC LIMIT {$chartLimit}")
        ->fetchAll(PDO::FETCH_ASSOC);
}
$chartRows = array_reverse($chartRows);

$threshold = 1500;
if ($selectedId > 0) {
    foreach ($endpoints as $ep) {
        if ((int)$ep['id'] === $selectedId) {
            $threshold = (int)$ep['latency_threshold_ms'];
            break;
        }
    }
} else {
    foreach ($endpoints as $ep) {
        $threshold = max($threshold, (int)$ep['latency_threshold_ms']);
    }
}

$peak = 100;
foreach ($chartRows as $row) {
    $peak = max($peak, (int)($row['latency_ms'] ?? 0));
}
$chartMax = (int)ceil(max($peak, $threshold) * 1.2 / 100) * 100;

// Build a dependency-free SVG line chart.
$svgW = 800;
$svgH = 190;
$left = 46;
$right = 12;
$top = 12;
$bottom = 28;
$plotW = $svgW - $left - $right;
$plotH = $svgH - $top - $bottom;
$points = [];
foreach ($chartRows as $i => $row) {
    $lat = (int)($row['latency_ms'] ?? 0);
    $x = $left + (count($chartRows) > 1 ? $i * $plotW / (count($chartRows) - 1) : $plotW / 2);
    $y = $top + $plotH - ($chartMax > 0 ? min($lat, $chartMax) / $chartMax * $plotH : 0);
    $points[] = [round($x, 1), round($y, 1), $lat];
}
$linePoints = '';
$areaPoints = '';
foreach ($points as $p) {
    $linePoints .= $p[0] . ',' . $p[1] . ' ';
}
if ($points !== []) {
    $areaPoints = $left . ',' . ($top + $plotH) . ' ' . $linePoints . $points[count($points) - 1][0] . ',' . ($top + $plotH);
}
$thresholdY = $top + $plotH - min($threshold, $chartMax) / $chartMax * $plotH;

$recentPings = $pdo->query("
    SELECT p.*, e.name AS endpoint_name
    FROM monitor_pings p JOIN monitor_endpoints e ON e.id = p.endpoint_id
    ORDER BY p.id DESC LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

$recentAlerts = $pdo->query("
    SELECT a.*, e.name AS endpoint_name
    FROM monitor_alerts a LEFT JOIN monitor_endpoints e ON e.id = a.endpoint_id
    ORDER BY a.id DESC LIMIT 8
")->fetchAll(PDO::FETCH_ASSOC);

function mon_status_badge(?string $status): string
{
    $status = $status ?: 'neutral';
    $class = in_array($status, ['ok', 'warning', 'critical'], true) ? $status : 'neutral';
    return '<span class="mon-badge mon-' . $class . '"><span class="mon-dot ' . $class . '"></span>' . mon_h($status) . '</span>';
}

mon_render_header('API Monitor - Dashboard');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>API Rate-Limit Monitor</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
<div class="mon-wrap">

    <div class="mon-page-head">
        <div>
            <h1><i class="fas fa-heart-pulse" style="color:#ea4335"></i> API Rate-Limit Monitor</h1>
            <p>Scheduled health checks for the external APIs your delivery pipeline depends on.</p>
        </div>
        <div class="mon-actions">
            <a href="endpoints.php" class="mon-btn"><i class="fas fa-server"></i> Endpoints</a>
            <a href="settings.php" class="mon-btn"><i class="fas fa-sliders-h"></i> Alerts &amp; Schedule</a>
        </div>
    </div>

    <nav class="mon-tabs">
        <a href="index.php" class="active"><i class="fas fa-gauge-high"></i> Dashboard</a>
        <a href="endpoints.php"><i class="fas fa-plug"></i> Endpoints</a>
        <a href="alerts.php"><i class="fas fa-bell"></i> Alert History</a>
        <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
    </nav>

    <div class="mon-grid mon-grid-4" style="margin-bottom:18px">
        <div class="mon-stat">
            <div class="mon-stat-icon" style="background:#1a73e8"><i class="fas fa-satellite-dish"></i></div>
            <div><strong><?= number_format((int)$day['pings']) ?></strong><span>Pings / 24h</span></div>
        </div>
        <div class="mon-stat">
            <div class="mon-stat-icon" style="background:#34a853"><i class="fas fa-check-circle"></i></div>
            <div><strong><?= mon_h($uptime) ?>%</strong><span>Success rate / 24h</span></div>
        </div>
        <div class="mon-stat">
            <div class="mon-stat-icon" style="background:#fbbc04"><i class="fas fa-stopwatch"></i></div>
            <div><strong><?= $day['avg_ms'] !== null ? (int)round((float)$day['avg_ms']) : 0 ?>ms</strong><span>Avg response time</span></div>
        </div>
        <div class="mon-stat">
            <div class="mon-stat-icon" style="background:<?= $issueCount > 0 ? '#ea4335' : '#9c27b0' ?>"><i class="fas fa-triangle-exclamation"></i></div>
            <div><strong><?= $issueCount ?></strong><span>Endpoints needing attention</span></div>
        </div>
    </div>

    <div class="mon-card">
        <h2>
            <i class="fas fa-chart-line" style="color:#1a73e8"></i> Response time history
            <span class="mon-sub">Last <?= count($chartRows) ?> pings &middot; <?= $alertCount ?> alerts in 24h</span>
        </h2>

        <div style="margin-bottom:12px" class="mon-actions">
            <a href="index.php" class="mon-btn mon-btn-sm <?= $selectedId === 0 ? 'mon-btn-primary' : '' ?>">All endpoints</a>
            <?php foreach ($endpoints as $ep): ?>
                <a href="index.php?endpoint_id=<?= (int)$ep['id'] ?>" class="mon-btn mon-btn-sm <?= $selectedId === (int)$ep['id'] ? 'mon-btn-primary' : '' ?>">
                    <?= mon_h($ep['name']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($chartRows === []): ?>
            <div class="mon-empty">
                <i class="fas fa-clock"></i>
                <strong>No pings recorded yet.</strong>
                <p style="margin:6px 0 14px">Run the worker once to populate the dashboard.</p>
                <?php if ($endpoints !== []): ?>
                    <button class="mon-btn mon-btn-primary" onclick="monPingFirst()"><i class="fas fa-play"></i> Ping now</button>
                <?php else: ?>
                    <a href="endpoints.php" class="mon-btn mon-btn-primary"><i class="fas fa-plus"></i> Add an endpoint</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <svg class="mon-chart" viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" preserveAspectRatio="none" role="img" aria-label="Response time chart">
                <?php foreach ([0, 1, 2, 3, 4] as $i): ?>
                    <?php $gy = $top + $plotH - $i * $plotH / 4; ?>
                    <line class="mon-chart-grid" x1="<?= $left ?>" y1="<?= $gy ?>" x2="<?= $svgW - $right ?>" y2="<?= $gy ?>"></line>
                    <text class="mon-chart-label" x="4" y="<?= $gy + 4 ?>"><?= (int)round($chartMax * $i / 4) ?>ms</text>
                <?php endforeach; ?>
                <?php if ($threshold <= $chartMax): ?>
                    <line class="mon-chart-limit" x1="<?= $left ?>" y1="<?= round($thresholdY, 1) ?>" x2="<?= $svgW - $right ?>" y2="<?= round($thresholdY, 1) ?>"></line>
                    <text class="mon-chart-label" x="<?= $svgW - $right - 118 ?>" y="<?= round($thresholdY, 1) - 5 ?>">threshold <?= $threshold ?>ms</text>
                <?php endif; ?>
                <polygon class="mon-chart-fill" points="<?= mon_h($areaPoints) ?>"></polygon>
                <polyline class="mon-chart-line" points="<?= mon_h($linePoints) ?>"></polyline>
                <?php foreach ($points as $i => $p): ?>
                    <?php if ($i % max(1, (int)ceil(count($points) / 12)) !== 0 && $i !== count($points) - 1) continue; ?>
                    <circle cx="<?= $p[0] ?>" cy="<?= $p[1] ?>" r="3" fill="<?= $p[2] > $threshold ? '#ea4335' : '#1a73e8' ?>"></circle>
                <?php endforeach; ?>
                <text class="mon-chart-label" x="<?= $left ?>" y="<?= $svgH - 6 ?>"><?= mon_h($chartRows[0]['checked_at']) ?></text>
                <text class="mon-chart-label" x="<?= $svgW - $right ?>" y="<?= $svgH - 6 ?>" text-anchor="end"><?= mon_h($chartRows[count($chartRows) - 1]['checked_at']) ?></text>
            </svg>
        <?php endif; ?>
    </div>

    <div class="mon-grid mon-grid-2">
        <div class="mon-card">
            <h2><i class="fas fa-server" style="color:#1a73e8"></i> Monitored endpoints</h2>
            <div class="mon-table-wrap">
                <table class="mon-table">
                    <thead>
                        <tr><th>Endpoint</th><th>Status</th><th>Rate left</th><th>Last check</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php if ($endpoints === []): ?>
                        <tr><td colspan="5" class="mon-muted">No endpoints configured. <a href="endpoints.php">Add one</a>.</td></tr>
                    <?php else: ?>
                        <?php foreach ($endpoints as $ep): ?>
                            <?php
                            $lastPing = $ep['last_ping_at'] ? mon_h($ep['last_ping_at']) : 'Never';
                            $remaining = $pdo->prepare("SELECT rate_remaining FROM monitor_pings WHERE endpoint_id = ? ORDER BY id DESC LIMIT 1");
                            $remaining->execute([(int)$ep['id']]);
                            $remainingValue = $remaining->fetchColumn();
                            ?>
                            <tr>
                                <td>
                                    <strong><?= mon_h($ep['name']) ?></strong><br>
                                    <span class="mon-muted mon-mono mon-truncate" title="<?= mon_h($ep['url']) ?>"><?= mon_h($ep['url']) ?></span>
                                </td>
                                <td><?= $ep['enabled'] ? mon_status_badge($ep['last_status'] ?: 'neutral') : '<span class="mon-badge mon-neutral">paused</span>' ?></td>
                                <td class="mon-mono"><?= $remainingValue !== false && $remainingValue !== null ? (int)$remainingValue : '&mdash;' ?></td>
                                <td class="mon-muted"><?= $lastPing ?></td>
                                <td><button class="mon-btn mon-btn-sm" onclick="monPing(<?= (int)$ep['id'] ?>, this)"><i class="fas fa-rotate"></i> Ping</button></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mon-card">
            <h2><i class="fas fa-bell" style="color:#f9ab00"></i> Recent alerts</h2>
            <div class="mon-table-wrap">
                <table class="mon-table">
                    <thead><tr><th>Time</th><th>Endpoint / Reason</th><th>Delivery</th></tr></thead>
                    <tbody>
                    <?php if ($recentAlerts === []): ?>
                        <tr><td colspan="3" class="mon-muted">No alerts yet - all thresholds are clear.</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentAlerts as $alert): ?>
                            <tr>
                                <td class="mon-muted"><?= mon_h($alert['created_at']) ?></td>
                                <td>
                                    <strong><?= mon_h($alert['endpoint_name'] ?: 'System') ?></strong><br>
                                    <span class="mon-muted"><?= mon_h($alert['reason']) ?></span>
                                    <div class="mon-muted mon-truncate" title="<?= mon_h($alert['message']) ?>"><?= mon_h($alert['message']) ?></div>
                                </td>
                                <td><span class="mon-badge mon-<?= in_array($alert['delivery_status'], ['sent', 'logged'], true) ? 'ok' : ($alert['delivery_status'] === 'suppressed' ? 'neutral' : 'warning') ?>"><?= mon_h($alert['delivery_status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div style="margin-top:14px"><a href="alerts.php" class="mon-btn mon-btn-sm">View full alert log <i class="fas fa-arrow-right"></i></a></div>
        </div>
    </div>

    <div class="mon-card">
        <h2><i class="fas fa-list-check" style="color:#1a73e8"></i> Historical pings</h2>
        <div class="mon-table-wrap">
            <table class="mon-table">
                <thead>
                    <tr><th>Checked at</th><th>Endpoint</th><th>HTTP</th><th>Latency</th><th>Rate limit</th><th>Result</th></tr>
                </thead>
                <tbody>
                <?php if ($recentPings === []): ?>
                    <tr><td colspan="6" class="mon-muted">No pings recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentPings as $ping): ?>
                        <tr>
                            <td class="mon-muted"><?= mon_h($ping['checked_at']) ?></td>
                            <td><?= mon_h($ping['endpoint_name']) ?></td>
                            <td class="mon-mono"><?= $ping['http_code'] ? (int)$ping['http_code'] : '&mdash;' ?></td>
                            <td class="mon-mono"><?= (int)$ping['latency_ms'] ?>ms</td>
                            <td class="mon-mono"><?= $ping['rate_remaining'] !== null ? (int)$ping['rate_remaining'] . '/' . ($ping['rate_limit'] !== null ? (int)$ping['rate_limit'] : '?') : '&mdash;' ?></td>
                            <td>
                                <?php if ($ping['success']): ?>
                                    <span class="mon-badge mon-ok">ok</span>
                                <?php else: ?>
                                    <span class="mon-badge mon-critical" title="<?= mon_h($ping['error_message'] ?: 'Upstream error') ?>">failed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="mon-card" style="background:#f8faff;border-color:#d2e3fc">
        <h2><i class="fas fa-circle-info" style="color:#1a73e8"></i> How it works</h2>
        <p class="mon-muted" style="margin:0;line-height:1.7">
            The worker runs on a schedule (cron / Task Scheduler / HTTP heartbeat), probes each enabled endpoint with cURL,
            records latency plus <span class="mon-mono">X-RateLimit-*</span> and <span class="mon-mono">Retry-After</span> headers,
            and fires a rate-limited alert when a configured threshold is crossed. Alerts are deduplicated by a cooldown window
            and delivered to Slack and/or email, with every event written to the dashboard and the monitor log.
        </p>
    </div>

    <div id="monToast" style="position:fixed;bottom:24px;right:24px;z-index:20000;display:none;background:#202124;color:#fff;padding:12px 18px;border-radius:8px;font-size:13px;box-shadow:0 4px 18px rgba(0,0,0,.25)"></div>
</div>

<script>
function monToast(message) {
    var box = document.getElementById('monToast');
    if (!box) return;
    box.textContent = message;
    box.style.display = 'block';
    setTimeout(function () { box.style.display = 'none'; }, 2600);
}

function monPing(id, button) {
    if (!button) return;
    var original = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Pinging';
    fetch('api.php?op=ping&id=' + encodeURIComponent(id), {credentials: 'same-origin'})
        .then(function (r) { return r.json(); })
        .then(function (data) {
            monToast(data.success
                ? 'Ping complete: HTTP ' + data.http_code + ' in ' + data.latency + 'ms' + (data.alerts ? ' (' + data.alerts + ' alert(s))' : '')
                : (data.message || 'Ping failed'));
            if (data.success) setTimeout(function () { location.reload(); }, 1100);
            else { button.disabled = false; button.innerHTML = original; }
        })
        .catch(function () { monToast('Could not reach the monitor API'); button.disabled = false; button.innerHTML = original; });
}

function monPingFirst() {
    var first = document.querySelector('button[onclick^="monPing("]');
    if (first) monPing(<?= $endpoints !== [] ? (int)$endpoints[0]['id'] : 0 ?>, first);
}

// Gentle auto-refresh so an open dashboard stays current without user action.
setTimeout(function () { location.reload(); }, 120000);
</script>

<?php mon_render_footer(); ?>
</body>
</html>
