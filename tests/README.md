# Exponential Basic tests

PHPUnit tests for the kernel, run from the site root after `composer install` (PHPUnit is a development
dependency):

```sh
vendor/bin/phpunit
```

| File | What it covers |
|---|---|
| `tests/tests/DatabaseDriverTest.php` | `escapeString()` round trips (quotes, backslashes, newlines, UTF-8), `LIMIT`/`OFFSET` paging through `limitSQL()` and the `Limit`/`Offset` parameters, empty strings where a number is expected, and that no module builds MySQL-only `LIMIT offset, count` |
| `tests/tests/ConnectionSettingsTest.php` | MySQL `Port` and `MySQLSocket`, the PostgreSQL connection string, the SQLite path, and that a missing SQLite database is an error unless `DatabaseSQLiteCreate=enabled` |
| `tests/tests/EmptyNumberTest.php` | empty strings written into integer and decimal columns end up as 0 on every engine (MySQL in strict mode included), and no module writes an uncast PHP variable into a numeric column |
| `tests/tests/ModuleCacheTest.php` | `[ModuleCache] TTL`, and the generation stamp that clears module view caches on a second node sharing the database |

## Database engines

Without settings the tests use SQLite files under `var/tmp/ebtest/`. Point them at a **throwaway** MySQL/MariaDB or
PostgreSQL database to test those engines; the tests create and drop their own tables (`ebtest_*` and
`eZModuleCache_Generation`), so never use a site's database.

```sh
# MySQL / MariaDB: use a port other than mysqli.default_port to test Port, and the socket to test MySQLSocket
EB_TEST_DB=mysql EB_TEST_DB_SERVER=127.0.0.1 EB_TEST_DB_PORT=3307 \
EB_TEST_DB_SOCKET=/run/mysqld/mysqld.sock EB_TEST_DB_NAME=ebtest \
EB_TEST_DB_USER=ebtest EB_TEST_DB_PASSWORD=secret vendor/bin/phpunit

# PostgreSQL: the port goes into the server string
EB_TEST_DB=postgresql EB_TEST_DB_SERVER="127.0.0.1 port=5432" \
EB_TEST_DB_NAME=ebtest EB_TEST_DB_USER=ebtest EB_TEST_DB_PASSWORD=secret vendor/bin/phpunit
```

Tests that need an engine other than the one selected are reported as skipped.
