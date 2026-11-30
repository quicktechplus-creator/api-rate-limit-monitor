<?php
declare(strict_types=1);

/**
 * Copy this file to config.php and edit it. config.php is git-ignored.
 *
 * Environment variables are also supported and are useful for containers/CI:
 *   MONITOR_PLATFORM, MONITOR_DB_DSN, MONITOR_DB_USER, MONITOR_DB_PASS,
 *   MONITOR_ADMIN_USER, MONITOR_ADMIN_PASS, MONITOR_WORKER_TOKEN,
 *   MONITOR_SLACK_WEBHOOK, MONITOR_ALERT_EMAIL,
 *   MONITOR_COOLDOWN_MINUTES, MONITOR_RETENTION_DAYS, MONITOR_TIMEZONE
 */
return [
    // 'standalone' = this project runs on its own.
    // 'qtp'        = reuse QTP Advertising's login, PDO and header/footer.
    // ''           = auto-detect (QTP is detected when advertising/headertop.php exists).
    'platform' => 'standalone',

    // Any PDO DSN. SQLite is great for a demo: 'sqlite:/path/to/monitor.sqlite'
    // MySQL example: 'mysql:host=127.0.0.1;dbname=api_monitor;charset=utf8mb4'
    'dsn'  => 'sqlite:' . __DIR__ . '/data/monitor.sqlite',
    'user' => '',
    'pass' => '',

    // Used only by the standalone platform's HTTP Basic dashboard auth.
    'admin_user' => 'admin',
    'admin_pass' => 'change-me',

    // Optional fixed worker token; a random one is generated and stored on first boot if blank.
    'worker_token' => '',

    // Optional alert channels. They can also be changed later on the Settings page.
    'slack_webhook_url' => '',
    'alert_email'       => '',

    'cooldown_minutes' => 30,
    'retention_days'   => 30,
    'timezone'         => 'UTC',
];
