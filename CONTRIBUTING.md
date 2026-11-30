# Contributing

Thanks for helping improve the API Rate-Limit Monitor.

## Getting set up

```bash
git clone <your-fork-url>
cd api-rate-limit-monitor
cp config.example.php config.php   # then edit the DSN and admin password
php -S localhost:8000
```

The project has no runtime Composer dependencies. `composer.json` is provided only for optional PSR-4 autoloading and the `composer test` shortcut.

## Before opening a pull request

```bash
php tests/run.php
find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 php -l
```

CI runs both commands on PHP 8.1 with `pdo_sqlite` and `curl`.

## Guidelines

- Keep `src/` free of host-application dependencies. Integration belongs in a `Platform` adapter.
- Add a test in `tests/` for any change to `Rules`, `Probe`, `Database` or `Notifier`.
- Never commit `config.php`, `logs/`, `data/`, tokens, webhook URLs or real credentials.
- Use clear commit messages and keep pull requests focused on one change.

## Reporting bugs

Open an issue with the PHP version, database driver, the failing request, and the relevant `logs/monitor.log` lines with secrets redacted.
