# Password settings reference

All settings are in `settings/site.ini`, group `[eZUserMain]`, with their defaults. Override them in
`settings/override/site.ini.append.php`:

```ini
[eZUserMain]
PasswordHashCost=12
```

Clear the INI cache after a change (`var/cache/ini`, or `bin/shell/clearcache.sh`). If PHP-FPM keeps
settings in OPcache, reload it.

| Setting | Default | Values | What it does |
|---|---|---|---|
| `PasswordHashAlgorithm` | `default` | `default`, `bcrypt`, `argon2i`, `argon2id` | Algorithm for `password_hash()`. `default` is PHP's `PASSWORD_DEFAULT`, which is bcrypt on PHP 7.4 to 8.6. Argon2 needs a PHP built with it; if it is missing, `default` is used. |
| `PasswordHashCost` | *(empty)* | empty, or `4` to `31` | bcrypt cost. Empty means PHP's default: 10 up to PHP 8.3, 12 from 8.4. Each step doubles the time of a check. Aim for 0.1 to 0.5 s per check on your server. Ignored for Argon2. |
| `PasswordRehashAtLogin` | `enabled` | `enabled`, `disabled` | At a successful login, store the password again when it is a legacy, wrapped or `bcrypt` (type 6) hash, or when `password_needs_rehash()` says the algorithm or cost changed. Leave it on. |
| `LegacyPasswordCutoff` | `disabled` | `disabled`, `enabled`, `YYYY-MM-DD` (optionally `YYYY-MM-DD HH:MM`) | From that moment on, plain legacy hashes (types 0, 1, 4) no longer log in: the user must reset the password by e-mail. A value that cannot be read is treated as `enabled` and logged. |
| `LegacyPasswordCutoffIncludesWrapped` | `disabled` | `enabled`, `disabled` | With the cutoff active, also refuse wrapped legacy hashes (types 8, 9), meaning users who have not logged in since the conversion. |
| `PasswordMaxAge` | `0` | days, `0` = never | A password older than this (counted from `PasswordChanged`) expires and must be changed at the next login. Users whose last change is unknown (`PasswordChanged = 0`) are not affected. The conversion sets `PasswordChanged` to the conversion time for them. |
| `PasswordResetTokenTTL` | `3600` | seconds | How long a "forgot password" link stays valid. It works once, and a newer link replaces the older one. |

## Settings used by the reset mail

| Setting | Group | Used for |
|---|---|---|
| `UserSiteURL`, else `SiteURL` | `[site]` | host name in the reset link (never the request's `Host:` header) |
| `UserSiteProtocol` | `[site]` | `http` or `https` in the reset link; if unset, the protocol of the current request |
| `ReminderMailFromAddress` | `[eZUserMain]` | sender of the reset mail (and envelope sender, `-f`) |

## Database columns

`eZUser_User` (added by `update/database/upgrade/<engine>/2.4.0.10-001-user-password-hash-type.sql`):

| Column | Type | Meaning |
|---|---|---|
| `Password` | varchar(50) | legacy hash (types 0, 1, 4); empty for every other type |
| `PasswordHash` | varchar(255) NULL | `password_hash()` hash (types 6 to 9) |
| `PasswordHashType` | int, default 0 | see the type table in [SECURITY.md](SECURITY.md) |
| `PasswordExpired` | int, default 0 | 1: the password must be changed at the next login |
| `PasswordChanged` | int, default 0 | Unix time the password was last set; 0 = unknown |

`eZSchema_Upgrade` (made by the upgrade runner): `Identifier` (the upgrade's file name) and `Applied` (Unix
time).

## PHP API

| Call | Purpose |
|---|---|
| `eZUser::authenticate( $login, $password )` | `array( 'status' => eZUser::AUTH_OK / AUTH_WRONG / AUTH_EXPIRED / AUTH_RESET_REQUIRED, 'user' => eZUser or false )` |
| `eZUser::validateUser( $login, $password )` | the user on `AUTH_OK`, else false (unchanged contract; now static) |
| `$user->setPassword( $clear ); $user->store();` | stores `password_hash()`, clears expiry, sets `PasswordChanged` |
| `$user->setPasswordExpired( true / false )` | expire or un-expire at once |
| `$user->passwordHashType()`, `$user->passwordExpired()`, `$user->passwordChanged()` | state |
| `eZPasswordHash::hash()`, `verify()`, `needsRehash()`, `wrap()`, `detectLegacyType()`, `refusedByCutoff()` | hashing primitives, usable without a database |
| `eZUserPasswordUpgrade::status()`, `wrapAll()`, `setExpired()` | the conversion and expiry, as the CLI uses them |
| `eZDBUpgrade` | versioned SQL upgrades: `available()`, `pending()`, `applied()`, `run( $dryRun )`, `tableExists()`, `columnExists()`, `indexExists()` |
