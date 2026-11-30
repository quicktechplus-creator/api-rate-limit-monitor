<?php
declare(strict_types=1);

namespace QtpApiMonitor;

use PDO;

/** Composition root for the whole project. Pages only talk to this class. */
final class App
{
    private static ?self $instance = null;

    private Config $config;
    private Platform $platform;
    private PDO $pdo;

    private function __construct(Config $config, Platform $platform, PDO $pdo)
    {
        $this->config = $config;
        $this->platform = $platform;
        $this->pdo = $pdo;
    }

    public static function boot(string $projectRoot): self
    {
        if (self::$instance instanceof self) {
            return self::$instance;
        }

        $config = Config::load($projectRoot);
        $platform = self::makePlatform($config);
        // Web pages need the session for CSRF; CLI workers/tests do not.
        if (PHP_SAPI !== 'cli') {
            $platform->startSession();
        }
        $pdo = $platform->pdo();

        try {
            Database::ensureSchema($pdo);
            Settings::seed($pdo, $config);
        } catch (\Throwable $e) {
            error_log('[API Monitor] Initialisation failed: ' . $e->getMessage());
        }

        self::$instance = new self($config, $platform, $pdo);
        return self::$instance;
    }

    private static function makePlatform(Config $config): Platform
    {
        $name = $config->platformName();
        $hostRoot = dirname(__DIR__, 3);

        // Zero-config drop-in: when this folder lives inside QTP Advertising,
        // use the QTP adapter unless the host explicitly asked for standalone.
        if ($name === 'qtp' || ($name === '' && is_file($hostRoot . '/advertising/headertop.php'))) {
            return new QtpPlatform($hostRoot);
        }

        $custom = (string)$config->get('platform_class', '');
        if ($custom !== '' && class_exists($custom)) {
            $instance = new $custom($config);
            if ($instance instanceof Platform) {
                return $instance;
            }
        }

        return new StandalonePlatform($config);
    }

    public static function config(): Config
    {
        return self::requireBooted()->config;
    }

    public static function pdo(): PDO
    {
        return self::requireBooted()->pdo;
    }

    public static function platform(): Platform
    {
        return self::requireBooted()->platform;
    }

    public static function setting(string $key, string $fallback = ''): string
    {
        return Settings::get(self::pdo(), $key, $fallback);
    }

    public static function setSetting(string $key, string $value): void
    {
        Settings::set(self::pdo(), $key, $value);
    }

    public static function requireLogin(): void
    {
        self::requireBooted()->platform->requireLogin();
    }

    public static function renderHeader(string $subtitle): void
    {
        self::requireBooted()->platform->renderHeader($subtitle);
    }

    public static function renderFooter(): void
    {
        self::requireBooted()->platform->renderFooter();
    }

    public static function isLoggedIn(): bool
    {
        return self::requireBooted()->platform->isLoggedIn();
    }

    private static function requireBooted(): self
    {
        if (!self::$instance instanceof self) {
            throw new \RuntimeException('App::boot() must be called before using the monitor services.');
        }
        return self::$instance;
    }
}
