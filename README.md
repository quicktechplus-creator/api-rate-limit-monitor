# API Rate-Limit Monitor & Alert Tool

A **standalone, dependency-free PHP project** that pings third-party APIs on a schedule, records latency and rate-limit headers, and alerts via Slack or email when thresholds are crossed. It ships with a dashboard showing historical pings.

It runs on its own with SQLite/MySQL and HTTP Basic auth, and it can be dropped into **QTP Advertising** through a single, isolated adapter — the core code has no knowledge of QTP.

```
advertising/monitor/   <- this directory is the repository root
├── index.php             dashboard + historical pings
├── endpoints.php         endpoint/threshold CRUD
├── settings.php          alerts, cooldown, worker token, cron help
├── alerts.php            alert log + worker log
├── api.php               JSON endpoints for manual pings
├── worker.php            CLI / HTTP scheduled worker
├── bootstrap.php         host-agnostic helpers
├── lib.php               compatibility facade over src/
├── src/                  framework-free domain code
│   ├── App.php             composition root
│   ├── Config.php          env + config.php loader
│   ├── Platform.php        host integration interface
│   ├── StandalonePlatform.php
│   ├── QtpPlatform.php     the ONLY QTP-aware file
│   ├── Database.php        MySQL/SQLite schema
│   ├── Settings.php
│   ├── Probe.php           cURL + header parsing
│   ├── Rules.php           pure threshold evaluation
│   ├── Notifier.php        cooldown + Slack/email delivery
│   └── Monitor.php         orchestration
├── tests/                 plain-PHP test suite (no PHPUnit)
├── .github/workflows/     CI lint + tests
├── config.example.php
└── composer.json           optional; works without Composer
```

## Features

- **Scheduled checks** — interval-aware worker for cron, Windows Task Scheduler or an HTTP heartbeat.
- **Rate-limit awareness** — parses `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset` and `Retry-After`.
- **Configurable thresholds** — latency, minimum remaining requests, timeout and per-endpoint check interval.
- **Notifications** — Slack incoming webhooks and email, with cooldown-based deduplication so a failing provider does not flood your inbox.
- **History** — every ping and alert is stored in the database and mirrored to `logs/monitor.log`.
- **Dashboard** — 24h stats, dependency-free SVG latency chart, endpoint status, alert feed and ping table.
- **Portable** — MySQL in production, SQLite for local demos/tests; no framework or Composer required.

## Quick start (standalone)

Requires PHP 8.0+ with `pdo`, `curl` and `json`. `pdo_sqlite` is recommended for the fastest demo.

```bash
cp config.example.php config.php
# Edit config.php: set a dsn and a strong admin_pass
php -S localhost:8000
```

Open `http://localhost:8000/index.php` and sign in with the configured `admin_user` / `admin_pass` (HTTP Basic). Tables and settings are created automatically, and a working demo endpoint for `https://api.github.com/rate_limit` is seeded on first boot. Press **Ping** on the dashboard to record the first check.

You can also configure everything with environment variables instead of `config.php`:

```bash
export MONITOR_DB_DSN='sqlite:/srv/monitor.sqlite'
export MONITOR_ADMIN_USER='admin'
export MONITOR_ADMIN_PASS='a-long-random-password'
php -S localhost:8000
```

## Scheduling

The worker honours each endpoint's own interval, so calling it every minute is cheap.

```bash
# One-off demo run (ignores intervals)
php worker.php --force

# Normal scheduled run
php worker.php --quiet

# Ping a single endpoint
php worker.php --force --endpoint=1

# Linux / cPanel cron - every 5 minutes
*/5 * * * * /usr/bin/php /path/to/monitor/worker.php --quiet

# HTTP heartbeat (the Settings page shows this exact URL with your token)
curl "https://example.com/monitor/worker.php?token=<worker-token>"
```

CLI calls need no token. HTTP calls require the secret token stored in `monitor_settings` (generated on first boot, regenerable from Settings).

## Alert rules

| Condition | Severity | Reason |
|---|---|---|
| HTTP 429 | critical | `rate_limited` |
| HTTP 5xx | critical | `server_error` |
| Connection failure / timeout | critical | `connection_error` |
| Latency above endpoint threshold | warning | `high_latency` |
| `X-RateLimit-Remaining` below endpoint threshold | warning | `low_rate_limit` |
| Any other 4xx | warning | `http_error` |

Suppressed breaches are still recorded in the alert history with status `suppressed`. Old pings and alerts are pruned using `retention_days` (default 30).

## Integrating into QTP Advertising

The integration is deliberately tiny. `src/QtpPlatform.php` is the only file that knows about QTP internals; it reuses the advertising shell for login, database credentials and header/footer rendering.

1. Copy this directory to `htdocs/advertising/monitor/` (or clone the repo there).
2. Leave `MONITOR_PLATFORM` unset. `App` auto-detects QTP when `advertising/headertop.php` exists two directories up. To be explicit, set `MONITOR_PLATFORM=qtp` or add `'platform' => 'qtp'` to `config.php`.
3. Add a link from the advertising navigation:

```php
<a href="/advertising/monitor/index.php" class="nav-item-link">
    <i class="fas fa-heart-pulse"></i> <span class="nav-label">API Monitor</span>
</a>
```

That's it. The monitor uses QTP's existing `getPDO()`, `getCurrentUserId()` and `qtp_render_header()` through the adapter, so no credentials are duplicated. The shared advertising stylesheet is optional — `styles.css` is fully self-contained.

### Using it in another host application

Implement `QtpApiMonitor\Platform` (session, PDO, auth, header/footer, base path), then point the config at it:

```php
// config.php
return [
    'platform'      => 'custom',
    'platform_class' => 'MyApp\\MonitorPlatform',
];
```

## Configuration reference

| Key / environment variable | Purpose | Default |
|---|---|---|
| `platform` / `MONITOR_PLATFORM` | `standalone`, `qtp`, `custom`, or empty for auto-detect | auto |
| `dsn` / `MONITOR_DB_DSN` | PDO DSN | none (required in standalone) |
| `user` / `MONITOR_DB_USER` | DB user | `root` |
| `pass` / `MONITOR_DB_PASS` | DB password | empty |
| `admin_user` / `MONITOR_ADMIN_USER` | Standalone dashboard user | `admin` |
| `admin_pass` / `MONITOR_ADMIN_PASS` | Standalone dashboard password | none (dashboard disabled) |
| `worker_token` / `MONITOR_WORKER_TOKEN` | HTTP worker secret | random on first boot |
| `slack_webhook_url` / `MONITOR_SLACK_WEBHOOK` | Slack channel webhook | empty |
| `alert_email` / `MONITOR_ALERT_EMAIL` | Alert recipient | empty |
| `cooldown_minutes` / `MONITOR_COOLDOWN_MINUTES` | Alert dedupe window | `30` |
| `retention_days` / `MONITOR_RETENTION_DAYS` | History retention | `30` |
| `timezone` / `MONITOR_TIMEZONE` | PHP default timezone | host default |

Runtime changes made on the Settings page are stored in `monitor_settings` and take precedence over these seeds.

## Tests

```bash
php tests/run.php       # no dependencies
composer test           # same thing, if you use Composer
```

The suite covers threshold rules, header parsing/injection rejection, and a full SQLite schema → settings → ping → cooldown flow. CI lints every PHP file and runs the suite on PHP 8.1.

## Security notes

- Dashboard/config pages require login (QTP session or standalone HTTP Basic); form changes are CSRF-protected.
- The HTTP worker uses `hash_equals` token comparison; CLI needs no token.
- Slack webhooks are restricted to `https://hooks.slack.com/` to prevent SSRF.
- Custom request headers are filtered for CRLF injection. Stored secrets are never rendered in ping history.
- Response bodies are discarded — only timing, status and header metadata are stored.
- `config.php`, `logs/`, `data/` and `vendor/` are git-ignored.

## License

MIT — see [LICENSE](LICENSE).
