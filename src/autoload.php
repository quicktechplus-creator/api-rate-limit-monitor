<?php
declare(strict_types=1);

/**
 * Tiny PSR-4 autoloader so the project works without Composer.
 * composer.json is included for teams that prefer `composer install`.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'QtpApiMonitor\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    $file = __DIR__ . '/' . $relative;
    if (is_file($file)) {
        require_once $file;
    }
});
