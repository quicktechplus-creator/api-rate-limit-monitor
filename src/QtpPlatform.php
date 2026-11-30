<?php
declare(strict_types=1);

namespace QtpApiMonitor;

use PDO;

/**
 * QTP Advertising adapter - the ONLY class that knows about host internals.
 *
 * It reuses the advertising shell for authentication, database credentials and
 * header/footer rendering. Swap this file out (or implement Platform directly)
 * to drop the monitor into another PHP application.
 */
final class QtpPlatform implements Platform
{
    private string $hostRoot;

    public function __construct(string $hostRoot)
    {
        $this->hostRoot = rtrim($hostRoot, '/\\');

        // Normally bootstrap.php already loaded the shell at global scope.
        // This is only a fallback for callers that boot App directly.
        if (!function_exists('getPDO')) {
            require_once $this->hostRoot . '/advertising/headertop.php';
        }
    }

    public function startSession(): void
    {
        if (function_exists('qtp_session_start')) {
            qtp_session_start();
        } elseif (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public function pdo(): PDO
    {
        return getPDO();
    }

    public function isLoggedIn(): bool
    {
        return function_exists('getCurrentUserId') && getCurrentUserId() !== null;
    }

    public function requireLogin(): void
    {
        if ($this->isLoggedIn()) {
            return;
        }

        $redirectUrl = urlencode($_SERVER['REQUEST_URI'] ?? $this->basePath() . '/index.php');
        header('Location: /myaccount/login.php?redirect_to=' . $redirectUrl);
        exit;
    }

    public function renderHeader(string $subtitle): void
    {
        if (function_exists('qtp_render_header')) {
            qtp_render_header('API Monitor', $subtitle, 'monitor');
        }
    }

    public function renderFooter(): void
    {
        $chatbot = $this->hostRoot . '/admin_chatbot.php';
        if (is_file($chatbot)) {
            require_once $chatbot;
        }
    }

    public function basePath(): string
    {
        return '/advertising/monitor';
    }
}
