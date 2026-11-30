<?php
declare(strict_types=1);

/** Dependency-free test runner. Works with plain `php tests/run.php`, no Composer needed. */

require_once dirname(__DIR__) . '/src/autoload.php';

$GLOBALS['mon_test_counts'] = ['pass' => 0, 'fail' => 0, 'skip' => 0];

function mon_test(string $name, callable $body): void
{
    try {
        $body();
        $GLOBALS['mon_test_counts']['pass']++;
        echo "  PASS  {$name}" . PHP_EOL;
    } catch (Throwable $e) {
        $GLOBALS['mon_test_counts']['fail']++;
        echo "  FAIL  {$name}" . PHP_EOL;
        echo '        ' . $e->getMessage() . PHP_EOL;
    }
}

function mon_skip(string $name, string $reason): void
{
    $GLOBALS['mon_test_counts']['skip']++;
    echo "  SKIP  {$name} ({$reason})" . PHP_EOL;
}

function mon_assert(bool $condition, string $message = 'Assertion failed'): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

echo 'API Rate-Limit Monitor test suite' . PHP_EOL . str_repeat('-', 36) . PHP_EOL;

require __DIR__ . '/RulesTest.php';
require __DIR__ . '/ProbeTest.php';
require __DIR__ . '/IntegrationTest.php';

$counts = $GLOBALS['mon_test_counts'];
echo str_repeat('-', 36) . PHP_EOL;
echo sprintf(
    'Result: %d passed, %d failed, %d skipped' . PHP_EOL,
    $counts['pass'],
    $counts['fail'],
    $counts['skip']
);

exit($counts['fail'] > 0 ? 1 : 0);
