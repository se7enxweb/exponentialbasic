# Anonymous install and upgrade reports

Exponential Basic's install and upgrade commands tell install.exponential.earth that a run started and how it
ended. The counts show which versions, PHP versions and databases are in use and how often an install or upgrade
fails, so the work goes where it helps. This page lists exactly what is sent and how to turn it off.

## Which commands report

| Command | Type | When |
|---|---|---|
| `bin/shell/ezinstaller.sh` | install | after the questions, and when the script ends |
| `php bin/shell/php/ezupgradedatabase.php` | upgrade | when upgrades run (not with `--status`, `--dry-run` or when there is nothing to do) |
| `php bin/shell/php/ezupgradepasswords.php` | upgrade | every run that is not `--dry-run` |
| `php bin/shell/php/exptelemetry.php` | either | the helper the shell installer uses; usable from your own scripts |

Nothing else reports: not the web site, not the admin, not cron jobs, and no Composer hook (`composer install`
and `composer create-project` never send anything).

A run that reports prints one line when it starts:

```
Anonymous install report to install.exponential.earth (a random run id, the version, PHP and database type; off: --no-telemetry, EXP_SETUP_TELEMETRY=0 or DO_NOT_TRACK=1). See documentation/TELEMETRY.md
```

## What is sent

Two small JSON documents per run, `POST https://install.exponential.earth/api/v1/telemetry`, following schema 2 of
[telemetry.schema.json](https://install.exponential.earth/schema/telemetry.schema.json):

1. when the run starts:

   ```json
   {"kind":"run","schema":2,"run_id":"5f0c3e1a9b7d4c2e8a6f1b3d5c7e9a0b","type":"install","channel":"basic",
    "internal":false,"exponential":"2.4.0.10","via":"server","events":["start"],"php":"8.4","db":"mysql"}
   ```

2. when it ends, the same with `"events":["auto.Final","result.success"]` (an install that worked),
   `["result.success"]` (an upgrade that worked) or `["result.failure"]`.

| Field | Value |
|---|---|
| `kind`, `schema` | always `"run"` and `2` |
| `run_id` | 32 random hexadecimal digits, made new for every run and never stored on your server. Both reports carry it, so the run is counted once even if one of the two calls is lost |
| `type` | `install` or `upgrade` |
| `channel` | `basic`; or the install path that started this one and handed its run over (`EXP_TELEMETRY_CHANNEL` and `EXP_TELEMETRY_RUN`, for example the Exponential Installer), so one run is not counted twice |
| `internal` | `true` only with `EXP_TELEMETRY_CHANNEL_INTERNAL=1` (see below) |
| `exponential` | the Exponential Basic version (`lib/version.php`); for an upgrade, the version it brings |
| `upgrade_from` | upgrades only, when known: the version before |
| `via` | always `server` (a command, not a browser) |
| `events` | `start`, then the result as above |
| `php` | PHP major and minor version, such as `8.4` |
| `db` | the database type from `site.ini [site] DatabaseImplementation`: `mysql`, `postgresql`, `sqlite`, or `other` (Informix) |

That is everything. A report never holds a host name, domain, path, user name, e-mail address, password,
setting, database name, error message or anything else about your site, and the receiver stores no IP address.
Only daily and monthly totals are published.

Each call is tried once and has 4 seconds; it never stops, slows down noticeably or fails an install or an
upgrade, also when install.exponential.earth cannot be reached.

## Turning it off

Any one of these stops every report (nothing is sent, and no line is printed):

| How | Scope |
|---|---|
| `--no-telemetry` on the command | that run |
| `EXP_SETUP_TELEMETRY=0` | every Exponential install path (the Exponential setup wizard and kickstarter, the Exponential Installer, xne, Basic) |
| `DO_NOT_TRACK=1` | the general opt-out of command line tools ([consoledonottrack.com](https://consoledonottrack.com)); any value but `0` or `false` |

```sh
DO_NOT_TRACK=1 php bin/shell/php/ezupgradepasswords.php
php bin/shell/php/ezupgradedatabase.php --no-telemetry
```

## Our own test runs

Demo rebuilds, CI and other test installs set `EXP_TELEMETRY_CHANNEL_INTERNAL=1`. Their runs are sent with
`"internal":true` and counted on a line of their own, never in the public figures.

## For scripts

```sh
RUN=$(php bin/shell/php/exptelemetry.php start --type=install --db=mysql)
# ... the install ...
EXP_TELEMETRY_RUN=$RUN php bin/shell/php/exptelemetry.php result --type=install --ok --db=mysql    # or --failed
```

`start` prints the run id on standard output and the notice on standard error. Options: `--type=install|upgrade`,
`--db=<engine>`, `--from=<version>` (upgrades), `--version=<version>` (default: `lib/version.php`),
`--no-telemetry`. The helper exits 0 whatever happens to the report; 2 means wrong usage. In PHP, the class is
`expBasicTelemetry` (`kernel/classes/expbasictelemetry.php`).
