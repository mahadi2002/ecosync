# Tests

```
composer install
vendor/bin/phpunit
```

- `tests/Unit` needs nothing else.
- `tests/Integration` needs MySQL or MariaDB. Each test class **wipes and rebuilds** the database named in `TEST_DB_NAME` (default `ecosync_test`) from `database/schema.sql` and `seed.sql`. It refuses to run on `ecosync`.
- With XAMPP running and the default `root` user with no password, nothing needs setting. Otherwise override the `TEST_DB_*` variables, for example in PowerShell: `$env:TEST_DB_PASS="secret"; vendor/bin/phpunit`.
- Without a reachable database the integration tests are skipped. CI sets `TEST_DB_REQUIRED=1`, so there they fail instead.

CI (`.github/workflows/ci.yml`) runs the whole suite on PHP 8.1, 8.2 and 8.5 with MariaDB 10.11 for pull requests to `main` that change more than documents or pictures.

## Coverage (SCRUM-40, NFR-06)

Coverage needs a driver: PCOV (faster) or Xdebug. Plain `vendor/bin/phpunit` does not need one and does not produce a report.

```
composer coverage
```

This runs the whole suite (same `TEST_DB_*` variables as above) and writes:

- `build/coverage/index.html`: the HTML report to open in a browser and save for the final report
- `build/clover.xml`: the same data in Clover format
- the text summary (overall and per class) on screen

`build/` is ignored by git. The script is the same as `php -d pcov.enabled=1 vendor/bin/phpunit --coverage-html build/coverage --coverage-clover build/clover.xml --coverage-text`.

Getting a driver:

- Linux: `sudo apt-get install php8.3-pcov` (match your PHP version), or `pecl install pcov`.
- XAMPP on Windows: XAMPP does not enable either by default. Download the Xdebug DLL that matches `php -v` (thread safety, x64, PHP version) from xdebug.org, put it in `C:\xampp\php\ext`, and add `zend_extension=xdebug` to `C:\xampp\php\php.ini`. Check with `php -v` (it should mention Xdebug). `composer coverage` sets `XDEBUG_MODE=coverage` itself; to run PHPUnit directly, set it first, for example in PowerShell: `$env:XDEBUG_MODE="coverage"; vendor/bin/phpunit --coverage-html build/coverage`.

If both are installed PHPUnit uses PCOV. Classes with no covered line at all are left out of the text summary but are in the HTML and Clover reports.

CI has a separate `coverage` job (PHP 8.2, PCOV) that prints the summary on the run page and uploads `build/coverage/`, `build/clover.xml` and the text summary as the `coverage-report` artifact. Its last step, `php bin/coverage-gate.php build/clover.xml 85`, fails the job when line coverage drops below 85% or when `RuleEngine` or `DeviceStateMachine` is not fully covered (SCRUM-80).

## Browser tests

`tests/browser/*.mjs` need Playwright with Chromium; each file says how to start it and what it needs. `first-visit.mjs` needs no database, so the Site workflow runs it on every pull request that changes `public/` and keeps its pictures as the `first-visit-pictures` artifact.

## Static analysis

`composer analyse` runs PHPStan at level 6 over `src/` and `public/api/` (config in `phpstan.neon`). It is a separate CI job named `PHPStan` and must pass. It needs `composer install` to have fetched `phpstan/phpstan` first. Fix the finding with a precise type (for example an `array<string, mixed>` or `list<...>` in the docblock) rather than ignoring it.
