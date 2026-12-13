# Passwords: questions and troubleshooting

## Questions

**Do my users have to do anything?**
No. Everyone logs in with the password they have. The conversion (`ezuserpasswords.php wrap`) protects the
stored hashes at once, and the next login stores each password as plain bcrypt.

**Do I have to run the conversion?**
The site works without it: old hashes keep logging in and are rehashed one by one at login. Until then,
though, users who do not log in keep a fast, unsalted hash in the database. Run it.

**Can I run the conversion while the site is live?**
Yes. It works in small transactions and never overwrites a row that changed after it was read.

**How long does it take?**
About 0.1 to 0.3 seconds per user at the default cost, so 10,000 users take 15 to 50 minutes. Run it in
`screen` or `tmux`. You can stop it and run it again: converted rows are skipped.

**Which PHP versions are supported?**
7.4, 8.0, 8.1, 8.2, 8.3, 8.4, 8.5 and 8.6. The release was tested on all of them, on SQLite, MariaDB and
PostgreSQL.

**Does Basic still use the Zeta Components?**
It uses the same components under 7x's maintained fork, `se7enxweb/expcomponents-*`. The class names (`ezc*`)
are unchanged, so extensions that use them need no change.

**Which databases?**
MySQL, MariaDB, SQLite, PostgreSQL and Informix. The Informix upgrade SQL follows Informix syntax but was not
run against an Informix server.

**What is the cost, and should I change it?**
The bcrypt work factor. Leave `PasswordHashCost` empty to follow PHP's default (12 since PHP 8.4). To measure,
time a login, which takes one check. If your server does it in under 0.1 s, a higher cost is affordable. Users
are rehashed to a new cost at their next login.

**Can I use Argon2id?**
Yes: `PasswordHashAlgorithm=argon2id`, if `php -r 'var_dump(defined("PASSWORD_ARGON2ID"));'` prints `true`.
Users move to it at their next login.

**What does the cutoff do to users who have not logged in for a year?**
With only `LegacyPasswordCutoff`, nothing: after the conversion they have a wrapped hash, which still logs
in. With `LegacyPasswordCutoffIncludesWrapped=enabled` too, they must reset by e-mail.

**Will my old backups still work?**
A backup from before the upgrade restores the old hashes, and the 2.4.0.10 code still logs those users in.
Run `wrap` again after restoring one.

**Does a restored `eZUser_User` from an old site work?**
Yes. Rows without a type (0) are recognised by the format of their hash. Run `wrap` afterwards.

**Is the old MD5 or MySQL hash still stored anywhere?**
Not in `eZUser_User` after `wrap`. It is still in every backup taken before, so treat those backups as
sensitive, or delete them once you no longer need them for a rollback.

**Is there a limit to password length?**
bcrypt uses the first 72 bytes. Passwords with a NUL byte are refused when they are set.

## Troubleshooting

**`FAIL: eZUser_User has no password columns yet`**
Run `php bin/shell/php/ezupgradedatabase.php` first.

**The upgrade stops with an error**
The command prints the statement and the database's message. Common causes:
- the database user may not run `ALTER TABLE`, so grant it or run the command as a user that can;
- SQLite: the database file or its directory is not writable by the user running the command;
- disk full.
Fix the cause and run the command again. Finished statements are skipped.

**A user cannot log in after the upgrade**
1. `php bin/shell/php/ezuserpasswords.php status`: is the user listed under "unknown format"? Then the old
   hash was not one Exponential Basic wrote, and the user must reset the password.
2. Is the cutoff on (`Legacy cutoff:` in `status`)? A user with a plain legacy hash then gets the
   "reset required" message.
3. Is a web node still running the old files? The old code cannot verify converted users. Update every node.
4. Look in the site log (`var/log/`) for `Bad login`, `Expired password` or `Legacy password refused`.

**The "forgot password" mail does not arrive**
- Check `ReminderMailFromAddress` and the server's mail setup (`sendmail_path` in `php.ini`). Before 2.4.0.10,
  `eZMail::send()` sent nothing when a sender was set; 2.4.0.10 sends the mail, so a mail problem on the
  server may only show up now.
- The page always says the mail was sent, whether or not the login exists. Check the site log for
  `Password reset asked for user ID … without a valid e-mail address`.
- On PHP-FPM, the mail is sent after the page has been delivered. On other SAPIs, it is sent at the end of
  the request.

**The reset link says "not valid"**
It was used already, it is older than `PasswordResetTokenTTL` (one hour by default), or a newer link was
requested since. Ask for a new link. Links from before 2.4.0.10 do not work anymore.

**The reset link points to the wrong host**
It is built from `[site] UserSiteURL` (else `SiteURL`) and `UserSiteProtocol`. Set them in
`settings/override/site.ini.append.php`.

**An expired user ends up on the login page again**
The change page allows an expired user (not logged in) for 15 minutes after the login. If the user waited
longer, logging in again starts a new 15 minutes.

**New classes not found (`Class "eZPasswordHash" not found`)**
Regenerate the autoload map with `php bin/shell/php/ezpgenerateautoloads.php -k --exclude=vendor`, then clear
the caches.

**`composer update` reports a conflict between `zetacomponents/...` and `se7enxweb/expcomponents-...`**
Since 2.4.0.10, Basic uses 7x's fork of the Zeta Components, the `se7enxweb/expcomponents-*` packages. Each one
replaces the upstream `zetacomponents/*` package of the same name. If a site's own `composer.json` still requires
`zetacomponents/<name>`, change it to `se7enxweb/expcomponents-<name>` and run `composer update` again.

**`Composer detected issues in your platform`**
The installed `vendor/` was resolved for a newer PHP than the one running. Run `composer install` (or
`composer update`) with the PHP version the site uses.
