<?php
declare(strict_types=1);

/**
 * Project bootstrap - deliberately host-agnostic.
 *
 * config.php (or environment) selects the Platform adapter - standalone by
 * default, 'qtp' when this folder is dropped into QTP Advertising. All
 * host-specific behaviour lives in src/*Platform.php; pages only use these
 * small helpers.
 */

require_once __DIR__ . '/src/autoload.php';

/*
 * Load the QTP shell at GLOBAL scope, before the app boots.
 *
 * A require executed inside a class method puts the included file's top-level
 * variables in that method's local scope. Older copies of
 * advertising/database.php read $dbConfig from global scope, which produces:
 *   Warning: Trying to access array offset on value of type null
 * Including it here keeps the host shell's globals intact.
 */
$projectRoot = __DIR__;
$config = QtpApiMonitor\Config::load($projectRoot);
$hostRoot = dirname(__DIR__, 3);
$platform = $config->platformName();
if ($platform === 'qtp' || ($platform === '' && is_file($hostRoot . '/advertising/headertop.php'))) {
    require_once $hostRoot . '/advertising/headertop.php';
}

QtpApiMonitor\App::boot($projectRoot);

if (!function_exists('mon_h')) {
    function mon_h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('mon_pdo')) {
    function mon_pdo(): PDO
    {
        return QtpApiMonitor\App::pdo();
    }
}

if (!function_exists('mon_setting')) {
    function mon_setting(string $key, string $fallback = ''): string
    {
        return QtpApiMonitor\App::setting($key, $fallback);
    }
}

if (!function_exists('mon_set_setting')) {
    function mon_set_setting(string $key, string $value): void
    {
        QtpApiMonitor\App::setSetting($key, $value);
    }
}

if (!function_exists('mon_csrf_token')) {
    function mon_csrf_token(): string
    {
        if (empty($_SESSION['mon_csrf'])) {
            $_SESSION['mon_csrf'] = bin2hex(random_bytes(16));
        }
        return (string)$_SESSION['mon_csrf'];
    }
}

if (!function_exists('mon_check_csrf')) {
    function mon_check_csrf(): bool
    {
        $sent = (string)($_POST['csrf_token'] ?? '');
        return $sent !== '' && hash_equals(mon_csrf_token(), $sent);
    }
}

if (!function_exists('mon_require_login')) {
    function mon_require_login(): void
    {
        QtpApiMonitor\App::requireLogin();
    }
}

if (!function_exists('mon_render_header')) {
    function mon_render_header(string $subtitle): void
    {
        QtpApiMonitor\App::renderHeader($subtitle);
    }
}

if (!function_exists('mon_render_footer')) {
    function mon_render_footer(): void
    {
        QtpApiMonitor\App::renderFooter();
    }
}
