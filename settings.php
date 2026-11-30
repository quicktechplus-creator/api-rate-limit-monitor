<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';
mon_require_login();

$notice = '';
$noticeType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!mon_check_csrf()) {
        $noticeType = 'error';
        $notice = 'Security check failed. Please reload the page and try again.';
    } else {
        $op = (string)($_POST['op'] ?? '');

        if ($op === 'save') {
            $webhook = trim((string)($_POST['slack_webhook_url'] ?? ''));
            $email = trim((string)($_POST['alert_email'] ?? ''));

            if ($webhook !== '' && stripos($webhook, 'https://hooks.slack.com/') !== 0) {
                $noticeType = 'error';
                $notice = 'Slack webhook URLs must start with https://hooks.slack.com/';
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $noticeType = 'error';
                $notice = 'Please enter a valid email address or leave the field empty.';
            } else {
                mon_set_setting('slack_webhook_url', $webhook);
                mon_set_setting('alert_email', $email);
                mon_set_setting('alert_cooldown_minutes', (string)max(0, min(10080, (int)($_POST['alert_cooldown_minutes'] ?? 30))));
                mon_set_setting('log_retention_days', (string)max(1, min(365, (int)($_POST['log_retention_days'] ?? 30))));
                mon_log('Settings updated by user #' . (int)getCurrentUserId());
                $notice = 'Notification settings saved.';
            }
        } elseif ($op === 'regenerate') {
            mon_set_setting('worker_token', bin2hex(random_bytes(16)));
            mon_log('Worker token regenerated');
            $notice = 'Worker token regenerated. Update any existing cron entry with the new token.';
        } elseif ($op === 'test') {
            $text = ':white_check_mark: *API Monitor* test notification - alerts are configured correctly.';
            $results = [];

            $webhook = trim(mon_setting('slack_webhook_url', ''));
            if ($webhook !== '') {
                $results[] = 'Slack: ' . (mon_post_slack($webhook, $text) ? 'delivered' : 'failed');
            } else {
                $results[] = 'Slack: not configured';
            }

            $email = trim(mon_setting('alert_email', ''));
            if ($email !== '') {
                $results[] = 'Email: ' . (mon_send_email($email, '[API Monitor] Test notification', 'Your API Monitor alert channel is working.') ? 'delivered' : 'failed');
            } else {
                $results[] = 'Email: not configured';
            }

            $results[] = 'Log: written';
            mon_log('Test notification requested: ' . implode(', ', $results));
            $notice = implode(' &middot; ', $results);
            $noticeType = strpos($notice, 'failed') === false ? 'success' : 'error';
        }
    }
}

$webhook = mon_setting('slack_webhook_url', '');
$email = mon_setting('alert_email', '');
$cooldown = mon_setting('alert_cooldown_minutes', '30');
$retention = mon_setting('log_retention_days', '30');
$token = mon_setting('worker_token', '');

$scheme = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
$host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$scriptDir = str_replace('\\', '/', (string)dirname($_SERVER['SCRIPT_NAME'] ?? '/monitor'));
$workerUrl = $scheme . '://' . $host . rtrim($scriptDir, '/') . '/worker.php?token=' . $token;
$cliPath = __DIR__ . DIRECTORY_SEPARATOR . 'worker.php';

mon_render_header('API Monitor - Settings');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings | API Monitor</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
<div class="mon-wrap">

    <div class="mon-page-head">
        <div>
            <h1><i class="fas fa-sliders-h" style="color:#1a73e8"></i> Monitor settings</h1>
            <p>Configure alert channels, deduplication and the schedule that drives the checks.</p>
        </div>
        <a href="index.php" class="mon-btn"><i class="fas fa-arrow-left"></i> Dashboard</a>
    </div>

    <nav class="mon-tabs">
        <a href="index.php"><i class="fas fa-gauge-high"></i> Dashboard</a>
        <a href="endpoints.php"><i class="fas fa-plug"></i> Endpoints</a>
        <a href="alerts.php"><i class="fas fa-bell"></i> Alert History</a>
        <a href="settings.php" class="active"><i class="fas fa-cog"></i> Settings</a>
    </nav>

    <?php if ($notice !== ''): ?>
        <div class="mon-notice <?= mon_h($noticeType) ?>"><?= $notice ?></div>
    <?php endif; ?>

    <div class="mon-grid mon-grid-2">
        <div class="mon-card">
            <h2><i class="fas fa-bell" style="color:#f9ab00"></i> Alert channels</h2>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= mon_h(mon_csrf_token()) ?>">
                <input type="hidden" name="op" value="save">
                <div class="mon-form-grid">
                    <div class="mon-field full">
                        <label for="slack_webhook_url">Slack incoming webhook URL</label>
                        <input id="slack_webhook_url" name="slack_webhook_url" type="url" value="<?= mon_h($webhook) ?>" placeholder="https://hooks.slack.com/services/...">
                        <span class="mon-muted">Only Slack's own webhook host is accepted. Leave blank to disable.</span>
                    </div>
                    <div class="mon-field">
                        <label for="alert_email">Alert email address</label>
                        <input id="alert_email" name="alert_email" type="email" value="<?= mon_h($email) ?>" placeholder="ops@example.com">
                    </div>
                    <div class="mon-field">
                        <label for="alert_cooldown_minutes">Alert cooldown (minutes)</label>
                        <input id="alert_cooldown_minutes" name="alert_cooldown_minutes" type="number" min="0" max="10080" value="<?= (int)$cooldown ?>">
                        <span class="mon-muted">0 disables deduplication.</span>
                    </div>
                    <div class="mon-field">
                        <label for="log_retention_days">Keep ping/alert history (days)</label>
                        <input id="log_retention_days" name="log_retention_days" type="number" min="1" max="365" value="<?= (int)$retention ?>">
                    </div>
                </div>
                <div class="mon-form-actions">
                    <button class="mon-btn mon-btn-primary" type="submit"><i class="fas fa-save"></i> Save settings</button>
                </div>
            </form>

            <form method="post" style="margin-top:18px;border-top:1px solid #e8eaed;padding-top:18px">
                <input type="hidden" name="csrf_token" value="<?= mon_h(mon_csrf_token()) ?>">
                <input type="hidden" name="op" value="test">
                <button class="mon-btn" type="submit"><i class="fas fa-paper-plane"></i> Send test notification</button>
                <span class="mon-muted" style="margin-left:8px">Verifies the configured channels end to end.</span>
            </form>
        </div>

        <div class="mon-card">
            <h2><i class="fas fa-clock" style="color:#34a853"></i> Scheduling</h2>
            <p class="mon-muted" style="margin:0 0 14px;line-height:1.7">
                The worker only pings endpoints whose own interval has elapsed, so it is safe to call it every minute.
                Choose whichever trigger matches your hosting setup.
            </p>

            <div class="mon-field" style="margin-bottom:14px">
                <label>Option 1 - cron / crontab (Linux, cPanel)</label>
                <div class="mon-code">*/5 * * * * /usr/bin/php <?= mon_h($cliPath) ?> --quiet</div>
            </div>

            <div class="mon-field" style="margin-bottom:14px">
                <label>Option 2 - Windows Task Scheduler</label>
                <div class="mon-code">php.exe "<?= mon_h($cliPath) ?>" --quiet</div>
            </div>

            <div class="mon-field">
                <label>Option 3 - HTTP heartbeat (no shell access)</label>
                <div class="mon-code"><?= mon_h($workerUrl) ?></div>
                <span class="mon-muted">Keep this URL private. It bypasses login with the worker token.</span>
            </div>

            <div style="margin-top:20px;border-top:1px solid #e8eaed;padding-top:18px">
                <h2 style="font-size:15px"><i class="fas fa-key" style="color:#1a73e8"></i> Worker token</h2>
                <div class="mon-code" id="monWorkerToken"><?= mon_h($token) ?></div>
                <form method="post" style="margin-top:12px" onsubmit="return confirm('Regenerate the token? Any saved heartbeat URL will stop working.')">
                    <input type="hidden" name="csrf_token" value="<?= mon_h(mon_csrf_token()) ?>">
                    <input type="hidden" name="op" value="regenerate">
                    <button class="mon-btn mon-btn-sm mon-btn-danger" type="submit"><i class="fas fa-rotate"></i> Regenerate token</button>
                </form>
            </div>
        </div>
    </div>

    <div class="mon-card">
        <h2><i class="fas fa-shield-halved" style="color:#22c55e"></i> What this protects</h2>
        <p class="mon-muted" style="margin:0;line-height:1.8">
            Latency spikes and 429 throttling on the external APIs your product depends on are detected before they
            silently slow a user flow. Every probe is logged for historical analysis, and repeated breaches are
            collapsed by the cooldown window so a failing provider does not flood your inbox.
        </p>
    </div>
</div>

<?php mon_render_footer(); ?>
</body>
</html>
