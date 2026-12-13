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
| `tests/tests/PasswordHashTest.php` | `eZPasswordHash` without a database: legacy hash vectors (MySQL `PASSWORD()`, md5), type detection, `password_hash()`/`password_verify()`, wrapping legacy hashes, `needsRehash()` and the cost setting, Argon2, the legacy cutoff, `PasswordMaxAge`, the reset-token lifetime |
| `tests/tests/PasswordUpgradeTest.php` | the password upgrade on a database: the versioned SQL upgrade (`eZDBUpgrade`: dry run, run, re-run, interrupted run), MD5 and MySQL users logging in before and after, `ezuserpasswords.php wrap` (`eZUserPasswordUpgrade`), rehash at login, the cutoff, the reset link (single use, expiry, newest only), expiry and forced change, new users |
| `tests/tests/TelemetryTest.php` | the anonymous install and upgrade reports (`expBasicTelemetry`, `bin/shell/php/exptelemetry.php`): only schema fields, the opt-outs (`--no-telemetry`, `EXP_SETUP_TELEMETRY=0`, `DO_NOT_TRACK`), internal runs, a run handed over by another install path, start and result as two calls of one run (cURL and PHP streams) against a local stand-in of the receiver, and that an unreachable receiver never fails; no test reaches the network |

## Database engines

Without settings the tests use SQLite files under `var/tmp/ebtest/`. Point them at a **throwaway** MySQL/MariaDB or
PostgreSQL database to test those engines; the tests create and drop their own tables (`ebtest_*`,
`eZModuleCache_Generation`, and for the password tests `eZUser_User`, `eZUser_Forgot` and `eZSchema_Upgrade`), so
never use a site's database.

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

## PHP versions

The tests run with PHPUnit 9.6 to 13; `composer install` picks the newest PHPUnit the running PHP supports
(PHPUnit 9.6 on PHP 7.4 to 8.3, 13 on 8.4 and later). They pass on PHP 7.4, 8.0, 8.1, 8.2, 8.3, 8.4, 8.5 and 8.6.
