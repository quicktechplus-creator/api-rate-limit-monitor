<?php
declare(strict_types=1);

namespace QtpApiMonitor;

use PDO;

/**
 * The seam between this reusable project and its host application.
 *
 * To integrate elsewhere, implement this interface and set
 * 'platform' => 'custom' plus your adapter class in config.php; or simply
 * copy src/QtpPlatform.php and change the three host-specific calls.
 */
interface Platform
{
    public function startSession(): void;

    public function pdo(): PDO;

    public function isLoggedIn(): bool;

    public function requireLogin(): void;

    public function renderHeader(string $subtitle): void;

    public function renderFooter(): void;

    public function basePath(): string;
}
