<?php
declare(strict_types=1);

namespace QtpApiMonitor;

/**
 * Configuration loader.
 *
 * Precedence: environment variables (good for CI/containers) are defaults,
 * then an optional, git-ignored config.php in the project root can override
 * them. Leaving 'platform' empty auto-detects a QTP Advertising host when
 * advertising/headertop.php exists two directories up. Nothing here knows
 * anything about QTP - that is the Platform layer's job.
 */
final class Config
{
    private array $values;

    private function __construct(array $values)
    {
        $this->values = $values;
    }

    public static function load(string $projectRoot): self
    {
        $env = static fn(string $key, string $default = ''): string => self::env($key, $default);

        $values = [
            'platform'          => $env('MONITOR_PLATFORM', ''),
            'dsn'               => $env('MONITOR_DB_DSN', ''),
            'user'              => $env('MONITOR_DB_USER', 'root'),
            'pass'              => $env('MONITOR_DB_PASS', ''),
            'admin_user'        => $env('MONITOR_ADMIN_USER', 'admin'),
            'admin_pass'        => $env('MONITOR_ADMIN_PASS', ''),
            'worker_token'      => $env('MONITOR_WORKER_TOKEN', ''),
            'slack_webhook_url' => $env('MONITOR_SLACK_WEBHOOK', ''),
            'alert_email'       => $env('MONITOR_ALERT_EMAIL', ''),
            'cooldown_minutes'  => (int)($env('MONITOR_COOLDOWN_MINUTES', '30') ?: 30),
            'retention_days'    => (int)($env('MONITOR_RETENTION_DAYS', '30') ?: 30),
            'timezone'          => $env('MONITOR_TIMEZONE', ''),
        ];

        $localFile = rtrim($projectRoot, '/\\') . '/config.php';
        if (is_file($localFile)) {
            $local = require $localFile;
            if (is_array($local)) {
                $values = array_merge($values, $local);
            }
        }

        if (!empty($values['timezone'])) {
            date_default_timezone_set((string)$values['timezone']);
        }

        return new self($values);
    }

    public function get(string $key, $default = null)
    {
        return array_key_exists($key, $this->values) ? $this->values[$key] : $default;
    }

    public function platformName(): string
    {
        return strtolower(trim((string)$this->get('platform', '')));
    }

    public function projectRoot(): string
    {
        return (string)$this->get('project_root', dirname(__DIR__));
    }

    private static function env(string $key, string $default): string
    {
        $value = getenv($key);
        return $value === false || $value === '' ? $default : (string)$value;
    }
}
