# Password storage in Exponential Basic: why bcrypt, and how wrapping protects existing users

This page explains the password storage of Exponential Basic 2.4.0.10. It is for site owners, administrators
and developers. To upgrade a site, follow [the upgrade guide](../upgrade/2.4.0.10-bcrypt-passwords.md).

## The old storage

Up to 2.4.0.9, every user had one hash in `eZUser_User.Password`:

| Database | Hash | Example (password `secret`) |
|---|---|---|
| MySQL, MariaDB, SQLite | MySQL 4.1 `PASSWORD()`: `'*' . upper(sha1(sha1(password, raw)))` | `*14E65567ABDB5135D0CFD9A70B3032C179A49EE7` |
| PostgreSQL, Informix | `md5(password)` | `5ebe2294ecd0e0f08eab7690d2a6ee69` |

Both hashes have three properties that matter once a copy of the database gets out, for example through a
stolen backup, an SQL injection anywhere in the site, or a hosting breach:

- **They are fast.** A current graphics card computes billions of MD5 or SHA-1 hashes per second. Every
  password of ordinary length can be found by trying.
- **They have no salt.** The same password always gives the same hash. One precomputed table, built once,
  covers every site in the world, and users with the same password are visible at a glance.
- **Login compared hashes in SQL**, `WHERE Password='<hash of what was typed>'`. That made the stored hash
  a password replacement in practice.

## The new storage

From 2.4.0.10 on, a password is stored with PHP's [`password_hash()`](https://www.php.net/password_hash), in
the new column `eZUser_User.PasswordHash`. The new column `PasswordHashType` records how the password is
stored.

- **bcrypt** is the default (`PASSWORD_DEFAULT`). Each hash has its own random 128-bit salt and a work factor
  (the *cost*). Each step of the cost doubles the work. PHP's default cost is 10 up to PHP 8.3 and 12 from
  PHP 8.4. At cost 12 one check takes about a quarter of a second, which is invisible at login and makes
  trying billions of passwords impractical.
- **Argon2i/Argon2id** can be chosen instead (`PasswordHashAlgorithm`), if PHP was built with it.
- **Rehash at login.** After a successful login the password is checked with `password_needs_rehash()` and
  stored again if its algorithm or cost differs from the settings. Raising `PasswordHashCost`, or upgrading
  PHP (8.4 raised the default cost), therefore upgrades every active user's hash over time with nothing to do.
- Checking uses `password_verify()`, which compares in constant time.

The type numbers are the same as in the Exponential 6 `ezuser.password_hash_type` column, so tools and
habits carry over:

| Type | Name | Where the hash is | Meaning |
|---|---|---|---|
| 0 | `legacy` | `Password` | not recorded yet: the format of the hash says whether it is `mysql` or `md5_password` |
| 1 | `md5_password` | `Password` | legacy MD5 |
| 4 | `mysql` | `Password` | legacy MySQL 4.1 `PASSWORD()` |
| 6 | `bcrypt` | `PasswordHash` | `password_hash()` with bcrypt, rehashed to 7 at login |
| 7 | `php_default` | `PasswordHash` | `password_hash()` with the configured algorithm (the normal state) |
| 8 | `bcrypt_md5` | `PasswordHash` | wrapped MD5: `password_hash(md5(password))` |
| 9 | `bcrypt_mysql` | `PasswordHash` | wrapped MySQL hash: `password_hash(mysql_hash(password))` |

## Wrapping: every user is protected at once

The obvious way to move from the old hashes to bcrypt is to wait until each user logs in, because only then
is the clear password known. Users who log in rarely, or never again, would keep their weak hash for years.

Exponential Basic does not wait. The conversion command
(`php bin/shell/php/ezuserpasswords.php wrap`) uses the old hash itself as the input of bcrypt:

```
stored before:  H = mysql_hash(password)                         (fast, unsalted)
stored after:   W = password_hash(H)            type 9            (salted, slow; H is deleted)
login:          password_verify(mysql_hash(typed), W)
then:           stored again as password_hash(typed), type 7      (plain bcrypt)
```

- **Immediate protection.** Right after the command, the database holds no fast hash anymore. A stolen copy
  only offers `W`, and trying passwords against `W` means a bcrypt computation for every guess.
- **No user action.** The login computes the old hash of what was typed, then verifies it against `W`. The
  user just types the same password as always.
- **Plain bcrypt at the next login.** The first successful login stores `password_hash(password)` (type 7),
  so the wrapping is temporary for active users.
- **The old hash alone does not log in.** Someone who has `H` (from an old backup, say) cannot type `H` as
  the password, because the login hashes what is typed first.
- **Proof that nobody is locked out.** For every user, `password_verify(H, W)` is true exactly when `W` was
  made from that user's `H`. The upgrade test (`tests/tests/PasswordUpgradeTest.php`) and the end-to-end
  check on a copy of a production database confirm it for every converted row.

A wrapped hash is as strong as bcrypt against offline attacks. Its only remaining weakness is that the
inner function is unsalted, so two users with the same password still get different `W` values (each bcrypt
has its own salt) but share the same `H` inside. That is why the rehash at login, and optionally the cutoff
for wrapped hashes, finish the job.

## The legacy cutoff

`LegacyPasswordCutoff` (disabled by default) stops plain legacy hashes from logging in. Set it to `enabled`
or to a date. A plain hash should no longer exist after the conversion, but one can come back through an
import, a restore of an old table, or a node still running old code. A user caught by the cutoff:

- gets *"Your password has to be reset"*, and only after typing the right password. A wrong password still
  gets the ordinary "wrong password" answer, so the message reveals nothing to someone guessing;
- is **not** rehashed: knowing a password that matches an old, possibly leaked, fast hash is not accepted as
  proof of identity. The user must prove it by e-mail ("Forgot password").

`LegacyPasswordCutoffIncludesWrapped=enabled` applies the same to wrapped hashes. Use it after a grace period
to retire every legacy-derived hash.

## Expiry

`PasswordExpired` (per user, set with `ezuserpasswords.php expire` or `eZUser::setPasswordExpired()`) and
`PasswordMaxAge` (days since `PasswordChanged`) make a password expire. A user with an expired password who
types it correctly is not logged in, but sent to the password change page. The page asks for the current
password once more and a new one, stores the new one with bcrypt, and logs the user in. The session marker
that allows this lasts 15 minutes and works for that one user only.

## Password reset

The "forgot password" flow was rewritten:

| | Before 2.4.0.10 | 2.4.0.10 |
|---|---|---|
| Token | `md5(microtime())`, guessable from the time of the request | 256 bits from `random_bytes()` |
| Stored | the token itself | its SHA-256 hash (first 128 bits), so a database copy holds no usable link |
| Lifetime | unlimited | `PasswordResetTokenTTL` seconds (default 3600), single use, only the newest link per user works |
| Result | a 7-character password mailed in clear text | the user chooses a new password on the site |
| Unknown login | "the user does not exist" (reveals which logins exist) | the same "mail sent" page for every request |
| Link host | the request's `Host:` header (allowed reset-link poisoning) | `site.ini [site] UserSiteURL` |
| Caching | normal | `Cache-Control: no-store`, `Referrer-Policy: no-referrer` |

Under PHP-FPM the reset mail is sent after the response has gone out, so the response time does not tell whether
the login exists. On other servers (Exponential Velocity, mod_php, the PHP built-in server) shutdown functions do
not reliably run per request, so the mail is sent before the response; there the response time can show that a
login with an e-mail address exists. Put a request filter in front of the form if that matters for the site.

## Timing and enumeration

- Every comparison of a password, hash or token uses `password_verify()` or `hash_equals()`.
- A login that does not exist costs one `password_verify()` against a dummy hash, the same as a wrong
  password.
- A legacy hash is checked in microseconds. The login then spends one `password_verify()` as well, so the
  timing does not reveal which accounts still have a legacy hash.
- The "expired" and "reset required" states are only shown after the right password.

## What this release does not do

- **Rate limiting.** Exponential Basic has no hook to limit login attempts. Put the site behind a request
  filter or web application firewall that limits `POST /user/login/` (for example `exp_request_shield`,
  fail2ban on the site's log, which records every bad login with the IP address, or the web server's rate
  limiting).
- **Password strength rules.** Registration and the change forms accept any non-empty password without NUL
  bytes, as before. bcrypt uses at most 72 bytes of a password.
- **Two-factor authentication.**
