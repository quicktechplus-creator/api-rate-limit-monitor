<?php
declare(strict_types=1);

namespace QtpApiMonitor;

use PDO;

/** Host-agnostic mode: own PDO connection and HTTP Basic dashboard auth. */
final class StandalonePlatform implements Platform
{
    private Config $config;
    private ?PDO $pdo = null;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    public function startSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public function pdo(): PDO
    {
        if (!$this->pdo instanceof PDO) {
            $dsn = (string)$this->config->get('dsn', '');
            if ($dsn === '') {
                throw new \RuntimeException(
                    'No database configured. Set MONITOR_DB_DSN or add a dsn value to config.php (see config.example.php).'
                );
            }
            $this->pdo = new PDO($dsn, (string)$this->config->get('user', ''), (string)$this->config->get('pass', ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        }
        return $this->pdo;
    }

    public function isLoggedIn(): bool
    {
        $user = (string)$this->config->get('admin_user', 'admin');
        $pass = (string)$this->config->get('admin_pass', '');
        $sentUser = (string)($_SERVER['PHP_AUTH_USER'] ?? '');
        $sentPass = (string)($_SERVER['PHP_AUTH_PW'] ?? '');

        return $pass !== ''
            && hash_equals($user, $sentUser)
            && hash_equals($pass, $sentPass);
    }

    public function requireLogin(): void
    {
        if ((string)$this->config->get('admin_pass', '') === '') {
            http_response_code(503);
            echo 'API Monitor is not secured. Set MONITOR_ADMIN_USER / MONITOR_ADMIN_PASS or values in config.php.';
            exit;
        }

        if ($this->isLoggedIn()) {
            return;
        }

        header('WWW-Authenticate: Basic realm="API Rate-Limit Monitor"');
        http_response_code(401);
        echo 'Authentication required to view the API Monitor.';
        exit;
    }

    public function renderHeader(string $subtitle): void
    {
        echo '<div class="mon-standalone-head">'
            . '<a href="' . htmlspecialchars($this->basePath() . '/index.php', ENT_QUOTES, 'UTF-8') . '">'
            . '<i class="fas fa-heart-pulse"></i> API Rate-Limit Monitor</a>'
            . '<span>' . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . '</span>'
            . '</div>';
    }

    public function renderFooter(): void
    {
        echo '<div class="mon-standalone-foot">'
            . 'API Rate-Limit Monitor &middot; <a href="README.md">Documentation</a>'
            . '</div>';
    }

    public function basePath(): string
    {
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        $dir = str_replace('\\', '/', dirname($script));
        return $dir === '.' || $dir === '/' ? '' : rtrim($dir, '/');
    }
}
