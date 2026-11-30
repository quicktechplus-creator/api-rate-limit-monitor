<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
mon_require_login();

$pdo = mon_pdo();
$notice = '';
$noticeType = 'success';

$messages = [
    'saved'   => ['success', 'Endpoint saved. The worker will pick it up on the next scheduled cycle.'],
    'deleted' => ['success', 'Endpoint and its ping history were removed.'],
    'toggled' => ['success', 'Endpoint state updated.'],
    'pong'    => ['success', 'Manual ping completed. Check the dashboard for the result.'],
];

if (isset($_GET['msg']) && isset($messages[$_GET['msg']])) {
    [$noticeType, $notice] = $messages[$_GET['msg']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!mon_check_csrf()) {
        $noticeType = 'error';
        $notice = 'Security check failed. Please reload the page and try again.';
    } else {
        $op = (string)($_POST['op'] ?? '');

        if ($op === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['name'] ?? ''));
            $url = trim((string)($_POST['url'] ?? ''));
            $headers = trim((string)($_POST['headers_json'] ?? ''));

            $interval = max(1, min(1440, (int)($_POST['interval_minutes'] ?? 15)));
            $timeout = max(500, min(60000, (int)($_POST['timeout_ms'] ?? 8000)));
            $latency = max(0, min(60000, (int)($_POST['latency_threshold_ms'] ?? 1500)));
            $minRemaining = max(0, min(100000, (int)($_POST['min_remaining'] ?? 10)));
            $enabled = isset($_POST['enabled']) ? 1 : 0;

            $parts = parse_url($url);
            $scheme = strtolower((string)($parts['scheme'] ?? ''));
            if ($name === '' || $url === '' || !filter_var($url, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
                $noticeType = 'error';
                $notice = 'Please provide a name and a valid http:// or https:// URL.';
            } elseif ($headers !== '' && !is_array(json_decode($headers, true))) {
                $noticeType = 'error';
                $notice = 'Custom headers must be valid JSON (for example: ["User-Agent: API-Rate-Limit-Monitor/1.0"]).';
            } else {
                if ($id > 0) {
                    $stmt = $pdo->prepare("
                        UPDATE monitor_endpoints
                        SET name = ?, url = ?, headers_json = ?, interval_minutes = ?, timeout_ms = ?,
                            latency_threshold_ms = ?, min_remaining = ?, enabled = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$name, $url, $headers ?: null, $interval, $timeout, $latency, $minRemaining, $enabled, $id]);
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO monitor_endpoints
                            (name, url, headers_json, interval_minutes, timeout_ms,
                             latency_threshold_ms, min_remaining, enabled)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$name, $url, $headers ?: null, $interval, $timeout, $latency, $minRemaining, $enabled]);
                }
                header('Location: endpoints.php?msg=saved');
                exit;
            }
        } elseif ($op === 'toggle' || $op === 'delete' || $op === 'ping') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                if ($op === 'toggle') {
                    $pdo->exec("UPDATE monitor_endpoints SET enabled = 1 - enabled WHERE id = {$id}");
                    header('Location: endpoints.php?msg=toggled');
                    exit;
                } elseif ($op === 'delete') {
                    $stmt = $pdo->prepare("DELETE FROM monitor_alerts WHERE endpoint_id = ?");
                    $stmt->execute([$id]);
                    $stmt = $pdo->prepare("DELETE FROM monitor_pings WHERE endpoint_id = ?");
                    $stmt->execute([$id]);
                    $stmt = $pdo->prepare("DELETE FROM monitor_endpoints WHERE id = ?");
                    $stmt->execute([$id]);
                    header('Location: endpoints.php?msg=deleted');
                    exit;
                } else {
                    mon_ping_endpoint($id);
                    header('Location: endpoints.php?msg=pong');
                    exit;
                }
            }
        }
    }
}

$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
if ($editId > 0) {
    $stmt = $pdo->prepare("SELECT * FROM monitor_endpoints WHERE id = ?");
    $stmt->execute([$editId]);
    $edit = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$form = $edit ?: [
    'id' => 0,
    'name' => '',
    'url' => '',
    'headers_json' => '',
    'interval_minutes' => 15,
    'timeout_ms' => 8000,
    'latency_threshold_ms' => 1500,
    'min_remaining' => 10,
    'enabled' => 1,
];

$endpoints = $pdo->query("SELECT * FROM monitor_endpoints ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

mon_render_header('API Monitor - Endpoints');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Endpoints | API Monitor</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
<div class="mon-wrap">

    <div class="mon-page-head">
        <div>
            <h1><i class="fas fa-plug" style="color:#1a73e8"></i> Monitored endpoints</h1>
            <p>Add the third-party APIs that matter to ad delivery and define when an alert should fire.</p>
        </div>
        <a href="index.php" class="mon-btn"><i class="fas fa-arrow-left"></i> Dashboard</a>
    </div>

    <nav class="mon-tabs">
        <a href="index.php"><i class="fas fa-gauge-high"></i> Dashboard</a>
        <a href="endpoints.php" class="active"><i class="fas fa-plug"></i> Endpoints</a>
        <a href="alerts.php"><i class="fas fa-bell"></i> Alert History</a>
        <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
    </nav>

    <?php if ($notice !== ''): ?>
        <div class="mon-notice <?= mon_h($noticeType) ?>"><?= mon_h($notice) ?></div>
    <?php endif; ?>

    <div class="mon-grid mon-grid-2">
        <div class="mon-card">
            <h2><i class="fas <?= $edit ? 'fa-edit' : 'fa-plus-circle' ?>" style="color:#1a73e8"></i> <?= $edit ? 'Edit endpoint #' . (int)$edit['id'] : 'Add an endpoint' ?></h2>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= mon_h(mon_csrf_token()) ?>">
                <input type="hidden" name="op" value="save">
                <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">

                <div class="mon-form-grid">
                    <div class="mon-field full">
                        <label for="name">Display name</label>
                        <input id="name" name="name" maxlength="120" required value="<?= mon_h($form['name']) ?>" placeholder="e.g. Payments API">
                    </div>
                    <div class="mon-field full">
                        <label for="url">Endpoint URL</label>
                        <input id="url" name="url" type="url" required value="<?= mon_h($form['url']) ?>" placeholder="https://api.github.com/rate_limit">
                    </div>
                    <div class="mon-field">
                        <label for="interval_minutes">Check every (minutes)</label>
                        <input id="interval_minutes" name="interval_minutes" type="number" min="1" max="1440" value="<?= (int)$form['interval_minutes'] ?>">
                    </div>
                    <div class="mon-field">
                        <label for="timeout_ms">Timeout (ms)</label>
                        <input id="timeout_ms" name="timeout_ms" type="number" min="500" max="60000" value="<?= (int)$form['timeout_ms'] ?>">
                    </div>
                    <div class="mon-field">
                        <label for="latency_threshold_ms">Latency alert above (ms)</label>
                        <input id="latency_threshold_ms" name="latency_threshold_ms" type="number" min="0" max="60000" value="<?= (int)$form['latency_threshold_ms'] ?>">
                    </div>
                    <div class="mon-field">
                        <label for="min_remaining">Rate-limit alert below</label>
                        <input id="min_remaining" name="min_remaining" type="number" min="0" max="100000" value="<?= (int)$form['min_remaining'] ?>">
                    </div>
                    <div class="mon-field full">
                        <label for="headers_json">Custom request headers (JSON, optional)</label>
                        <textarea id="headers_json" name="headers_json" placeholder='["User-Agent: API-Rate-Limit-Monitor/1.0", "Authorization: Bearer ..."]'><?= mon_h($form['headers_json'] ?? '') ?></textarea>
                        <span class="mon-muted">Use a list of <span class="mon-mono">"Name: Value"</span> strings. Secrets are stored in this database and never shown in ping history.</span>
                    </div>
                    <div class="mon-field full">
                        <label class="mon-checkbox">
                            <input type="checkbox" name="enabled" value="1" <?= (int)$form['enabled'] === 1 ? 'checked' : '' ?>>
                            Enabled (include in scheduled checks)
                        </label>
                    </div>
                </div>

                <div class="mon-form-actions">
                    <button class="mon-btn mon-btn-primary" type="submit"><i class="fas fa-save"></i> <?= $edit ? 'Save changes' : 'Add endpoint' ?></button>
                    <?php if ($edit): ?><a href="endpoints.php" class="mon-btn">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>

        <div class="mon-card">
            <h2><i class="fas fa-list" style="color:#1a73e8"></i> Configured endpoints <span class="mon-sub"><?= count($endpoints) ?> total</span></h2>
            <div class="mon-table-wrap">
                <table class="mon-table">
                    <thead>
                        <tr><th>Name</th><th>Interval</th><th>Last status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php if ($endpoints === []): ?>
                        <tr><td colspan="4" class="mon-muted">No endpoints yet. Add one with the form.</td></tr>
                    <?php else: ?>
                        <?php foreach ($endpoints as $ep): ?>
                            <tr>
                                <td>
                                    <strong><?= mon_h($ep['name']) ?></strong><br>
                                    <span class="mon-muted mon-mono mon-truncate" title="<?= mon_h($ep['url']) ?>"><?= mon_h($ep['url']) ?></span>
                                </td>
                                <td class="mon-muted"><?= (int)$ep['interval_minutes'] ?> min</td>
                                <td>
                                    <?php if (!(int)$ep['enabled']): ?>
                                        <span class="mon-badge mon-neutral">paused</span>
                                    <?php else: ?>
                                        <span class="mon-badge mon-<?= in_array($ep['last_status'], ['ok', 'warning', 'critical'], true) ? mon_h($ep['last_status']) : 'neutral' ?>">
                                            <?= mon_h($ep['last_status'] ?: 'pending') ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="mon-actions">
                                        <a href="endpoints.php?edit=<?= (int)$ep['id'] ?>" class="mon-btn mon-btn-sm"><i class="fas fa-edit"></i></a>
                                        <form method="post" onsubmit="return confirm('Run a ping now?')">
                                            <input type="hidden" name="csrf_token" value="<?= mon_h(mon_csrf_token()) ?>">
                                            <input type="hidden" name="op" value="ping">
                                            <input type="hidden" name="id" value="<?= (int)$ep['id'] ?>">
                                            <button class="mon-btn mon-btn-sm" title="Ping now"><i class="fas fa-rotate"></i></button>
                                        </form>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= mon_h(mon_csrf_token()) ?>">
                                            <input type="hidden" name="op" value="toggle">
                                            <input type="hidden" name="id" value="<?= (int)$ep['id'] ?>">
                                            <button class="mon-btn mon-btn-sm" title="<?= (int)$ep['enabled'] ? 'Pause' : 'Enable' ?>"><i class="fas <?= (int)$ep['enabled'] ? 'fa-pause' : 'fa-play' ?>"></i></button>
                                        </form>
                                        <form method="post" onsubmit="return confirm('Delete this endpoint and all of its ping history?')">
                                            <input type="hidden" name="csrf_token" value="<?= mon_h(mon_csrf_token()) ?>">
                                            <input type="hidden" name="op" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$ep['id'] ?>">
                                            <button class="mon-btn mon-btn-sm mon-btn-danger" title="Delete"><i class="fas fa-trash"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mon-card" style="background:#f8faff;border-color:#d2e3fc">
        <h2><i class="fas fa-lightbulb" style="color:#1a73e8"></i> Threshold cheat sheet</h2>
        <ul class="mon-muted" style="margin:0;padding-left:20px;line-height:1.9;font-size:13px">
            <li><strong>HTTP 429</strong> or <strong>5xx</strong> raises a critical alert immediately.</li>
            <li><strong>Latency above</strong> the configured value raises a warning, catching slow upstream APIs early.</li>
            <li><strong>Rate remaining below</strong> the configured value warns before a provider starts throttling your requests.</li>
            <li>Repeated breaches of the same type are suppressed for the cooldown window set on the Settings tab.</li>
        </ul>
    </div>
</div>

<?php mon_render_footer(); ?>
</body>
</html>
