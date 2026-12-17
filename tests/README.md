# Tests

```
composer install
vendor/bin/phpunit
```

- `tests/Unit` needs nothing else.
- `tests/Integration` needs MySQL or MariaDB. Each test class **wipes and rebuilds** the database named in `TEST_DB_NAME` (default `ecosync_test`) from `database/schema.sql` and `seed.sql`. It refuses to run on `ecosync`.
- With XAMPP running and the default `root` user with no password, nothing needs setting. Otherwise override the `TEST_DB_*` variables, for example in PowerShell: `$env:TEST_DB_PASS="secret"; vendor/bin/phpunit`.
- Without a reachable database the integration tests are skipped. CI sets `TEST_DB_REQUIRED=1`, so there they fail instead.

CI (`.github/workflows/ci.yml`) runs the whole suite on PHP 8.1 and 8.2 with MariaDB 10.11 for every pull request.
