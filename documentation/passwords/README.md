# Passwords in Exponential Basic

Since 2.4.0.10, Exponential Basic stores passwords with PHP's `password_hash()` (bcrypt by default).

| Document | For |
|---|---|
| [Upgrade guide](../upgrade/2.4.0.10-bcrypt-passwords.md) | site owners upgrading an existing site: backup, steps, verification, rollback |
| [SECURITY.md](SECURITY.md) | why bcrypt, how wrapping protects every existing user at once, the cutoff, expiry, the reset link |
| [SETTINGS.md](SETTINGS.md) | every setting, the database columns and the PHP API |
| [CLI.md](CLI.md) | `ezupgradedatabase.php` and `ezuserpasswords.php` |
| [FAQ.md](FAQ.md) | questions and troubleshooting |
| [Release notes](../../doc/changelogs/2.4.0.10.md) | everything that changed in 2.4.0.10 |

Tests: `tests/tests/PasswordHashTest.php` (hashing, type detection, wrap, rehash, cutoff, age) and
`tests/tests/PasswordUpgradeTest.php` (the whole upgrade on a database: MD5 and MySQL users, versioned SQL
upgrade, wrap, login rehash, cutoff, reset link, expiry). See [tests/README.md](../../tests/README.md).
