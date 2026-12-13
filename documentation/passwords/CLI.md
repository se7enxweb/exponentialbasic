# Password and database upgrade commands

Both commands can be run from any directory: they change to the site root themselves. They read the
database settings from the site's `site.ini`. Run them as the user that owns the site's files. Exit status:
`0` success, `1` failure, `2` wrong usage.

## `bin/shell/php/ezupgradedatabase.php`

Runs the versioned SQL upgrades of `update/database/upgrade/<engine>/` on the site's database. The engine is
`mysql` (MySQL and MariaDB), `postgresql`, `sqlite` or `informix`.

```sh
php bin/shell/php/ezupgradedatabase.php --status    # every upgrade, "done" or "pending"
php bin/shell/php/ezupgradedatabase.php --dry-run   # the statements that would run or be skipped
php bin/shell/php/ezupgradedatabase.php             # run the pending upgrades
```

- Upgrade files are named `<version>-<NNN>-<name>.sql` and run in version order (`2.4.0.9` before `2.4.0.10`),
  then by number.
- Each finished upgrade is recorded in `eZSchema_Upgrade` and never runs again.
- **Idempotent statements.** Before a statement runs, `ALTER TABLE t ADD [COLUMN] c` is skipped when `t.c`
  exists, `CREATE TABLE t` when `t` exists, and `CREATE [UNIQUE] INDEX i ON t` when the index exists. An
  upgrade that stopped half way (MySQL commits each `ALTER TABLE` at once) can therefore simply run again.
- The command stops at the first failing statement, prints the database's error, and exits with 1. Fix the
  cause and run it again.

**Writing an upgrade (for developers):** add one file per engine, all with the same name, to
`update/database/upgrade/{mysql,postgresql,sqlite,informix}/`. End each statement with `;` at the end of a
line, and use `--` comment lines. Statements other than the three guarded kinds must be safe to run twice,
for example `UPDATE … WHERE` on a condition that the update itself makes false.
`tests/tests/PasswordUpgradeTest.php::testEveryEngineHasTheSameUpgrades` checks that every engine has the
same files.

## `bin/shell/php/ezuserpasswords.php`

```sh
php bin/shell/php/ezuserpasswords.php status
php bin/shell/php/ezuserpasswords.php wrap [--dry-run] [--batch=200]
php bin/shell/php/ezuserpasswords.php expire   (--login=<login> | --id=<id> | --legacy | --all)
php bin/shell/php/ezuserpasswords.php unexpire (--login=<login> | --id=<id> | --all)
```

Every subcommand except `status` needs the database upgrade (`ezupgradedatabase.php`) first, and says so if
it has not run.

### `status`

How many users have which kind of hash, how many are expired, and the cutoff setting. Example:

```
Users: 1250
  bcrypt_mysql               1180
  php_default                  69
  legacy (unknown format)       1
Expired: 0
Legacy hashes of an unknown format (cannot be wrapped; these users must reset their password), user IDs: 731
Legacy cutoff: disabled
```

`mysql (legacy)` and `md5_password (legacy)` are hashes that are not converted yet; run `wrap`.

### `wrap`

Wraps every legacy hash in `password_hash()` (see [SECURITY.md](SECURITY.md)). Users keep their passwords.

- `--dry-run`: count, change nothing.
- `--batch=N`: rows per transaction (default 200). Progress is printed after each batch.
- Safe while the site is live. A row is only changed if it still holds the hash that was read, so a user
  who logs in meanwhile keeps the new hash.
- Idempotent: rows already converted are skipped.
- For users whose last password change is unknown, it sets `PasswordChanged` to now, so that
  `PasswordMaxAge` counts from the conversion.
- Time: one `password_hash()` per user, about 0.1 to 0.3 s at the default cost.

### `expire` / `unexpire`

Marks passwords expired (`PasswordExpired = 1`) or clears the mark.

- `--login=<login>` or `--id=<id>`: one user.
- `--legacy` (expire only): every user not yet on plain `password_hash()` (types 0, 1, 4, 8, 9).
- `--all`: every user.

An expired user who types the right password is sent to the password change page, chooses a new password,
and is then logged in.
