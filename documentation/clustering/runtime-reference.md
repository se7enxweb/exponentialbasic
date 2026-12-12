# Runtime reference: how Exponential Basic uses databases, files and caches

**Scope.** The facts every other clustering page builds on: which database engines Exponential Basic 2.4 talks
to and how they are configured, how sessions, carts, page statistics and the caches behave, which directories
the application writes to, and how it handles concurrency. Everything here was read from the code of
Exponential Basic 2.4.0.8; file names are given so the statements can be checked again after any upgrade.

**Audience.** Administrators planning a cluster, and developers changing the database layer.

---

## 1. Database layer

### 1.1 How a connection is chosen

`kernel/classes/ezdb.php`, `eZDB::globalDatabase()`, reads `settings/site.ini` (with overrides) section `[site]`
and builds one connection per request:

| `DatabaseImplementation` | Driver class | File | PHP extension |
|---|---|---|---|
| `sqlite` | `eZSQLite3DB` | `kernel/classes/ezsqlite3db.php` | `sqlite3` |
| `mysql` | `eZMySQLDB` | `kernel/classes/ezmysqldb.php` | `mysqli` (MySQL and MariaDB) |
| `postgresql` | `eZPostgreSQLDB` | `kernel/classes/ezpostgresqldb.php` | `pgsql` |
| `informix` | `eZInformixDB` | `kernel/classes/ezinformixdb.php` | `ifx` (historical) |

Any other value prints `Database error: have no support for <value>`.

The `[DatabaseSettings]` section further down in `site.ini` (with `UseSlaveServer`, `SlaveServerArray[]`,
`ImplementationAlias[]` and similar) is **not read by Exponential Basic's database layer**. It is carried in the
file for code shared with the Exponential 6 kernel. Replica (slave) reads are therefore not available through
settings; see [MySQL and MariaDB](mysql-mariadb.md#12-no-readwrite-split).

### 1.2 Settings that are read

```ini
[site]
DatabaseImplementation=sqlite        # sqlite | mysql | postgresql | informix
# SQLite
DatabaseSQLitePath=var/site/db/demo/ # directory (see 1.3)
DatabaseSQLiteFile=site-demo.db
DatabaseSQLiteCreate=disabled        # enabled only while installing (see 1.3)
# MySQL / MariaDB / PostgreSQL
Server=localhost                     # MySQL: also host:port; PostgreSQL: may carry libpq keywords ("host port=6432")
Database=ezpbasicdbname
User=ezpbasicdbuser
Password=...
Port=3306                            # MySQL/MariaDB TCP port (read since 2.4.0.8)
MySQLSocket=disabled                 # MySQL/MariaDB Unix socket for Server=localhost (works since 2.4.0.8)

[ModuleCache]                        # since 2.4.0.8, see section 4
TTL=3600
ClusterInvalidation=enabled
```

Put site-specific values in `settings/override/site.ini.append` (or `.append.php`), never in
`settings/site.ini`, which an upgrade replaces.

### 1.3 SQLite driver (`eZSQLite3DB`)

- **Path.** The file opened is `DatabaseSQLitePath` and `DatabaseSQLiteFile` joined. Since 2.4.0.8 a path without a
  trailing slash gets one; if only the old joined name exists (`var/site/db/demo` + `site-demo.db` =
  `var/site/db/demosite-demo.db`, what older versions opened), that file is still used.
- **Missing file.** Since 2.4.0.8 a missing database file stops the request: "Database not available" with status
  503 and `Retry-After` on the web, the full path in the PHP error log, and on the command line the message on
  STDERR with exit code 1. The file (and its directory) is created only with `DatabaseSQLiteCreate=enabled`, for an
  installation; otherwise the database is opened without `SQLITE3_OPEN_CREATE`. Older versions created the
  directory and an **empty** file, so a missing or unmounted database directory started the site on an empty
  database. The database file must still never live on a network mount (see
  [SQLite in a cluster](sqlite.md#2-never-over-nfs)).
- **Journal mode.** Every connection runs `PRAGMA journal_mode = wal;`. WAL is persistent in the file, so after
  the first connection the database stays in WAL mode. If the pragma fails (busy), the connection carries on in
  whatever mode the file is in.
- **Busy handling.** `SQLite3::busyTimeout(30000)`: a writer waits up to 30 seconds for a lock. On top of that,
  `query()` retries a statement that still fails with `SQLITE_BUSY` (5) or `SQLITE_LOCKED` (6) up to five times,
  sleeping 100, 200, 300, 400 and 500 ms.
- **Transactions.** `begin()` sends `BEGIN TRANSACTION` only at depth 0 and counts nesting; `commit()` sends
  `COMMIT` when the depth returns to 0; `rollback()` resets the depth and rolls back. Nested `begin()` calls are
  therefore safe on SQLite.
- **Locks.** `lock()` and `unlock()` are no-ops. Concurrency control comes from SQLite's own database-level
  locking: only one writer at a time, readers never block in WAL mode.
- **IDs.** `nextID()` computes `MAX(ID)+1`. Within one database file this is safe because the insert that uses it
  happens inside the same write transaction; across two files (two nodes, each with its own database) the same ID
  is handed out twice. Per-node SQLite files are never merged.
- **Extras.** An `md5()` SQL function is registered so queries written for MySQL work.

### 1.4 MySQL and MariaDB driver (`eZMySQLDB`)

- **Connection.** Since 2.4.0.8: `mysqli_real_connect()` with the host from `Server`, the port from `Port` (or from
  `Server=host:port`) and the socket from `MySQLSocket` (unless `disabled` or empty), then `mysqli_select_db(
  Database )`. With `Server=localhost` mysqli connects through the socket and ignores the port; use `127.0.0.1` or
  another host name for TCP. An empty or non-numeric `Port` leaves the choice to `mysqli.default_port`.
- **Before 2.4.0.8** the driver called `mysqli_connect( Server, User, Password )` without port or socket, and
  `MySQLSocket` changed `mysql.default_socket`, which mysqli does not read. Such sites set `mysqli.default_port` or
  `mysqli.default_socket` in the PHP configuration of the site (FPM pool or `.user.ini`).
- **Retries.** A failed connection is retried four times with 5 seconds between attempts (up to about 20 seconds),
  then the driver prints `Couldn't connect to database` and ends the request. On PHP 8.1 and later mysqli's default
  report mode throws `mysqli_sql_exception` on a failed connection instead of returning `false`; since 2.4.0.8 the
  driver catches it during the connection, so the retries happen. Exponential Basic does not change the report
  mode, so a failed query can still end as a PHP fatal error page. Health checks
  must therefore look at the response **content**, not only the status code (see
  [Load balancers](load-balancers.md#2-what-a-health-check-must-prove)).
- **Character set.** The driver sends no `SET NAMES`; the connection uses the client library's default. Keep the
  server's default character set equal to the one the data was written with.
- **Locks and IDs.** `lock( $table )` sends `LOCK TABLES <table> WRITE`, `unlock()` sends `UNLOCK TABLES`,
  `nextID()` reads `SELECT ID ... ORDER BY ID DESC LIMIT 1` and adds one. The kernel calls `lock()` about 270 times
  and `nextID()` about 245 times. In MySQL, `LOCK TABLES` implicitly commits an open transaction, and `UNLOCK
  TABLES` commits too; the table lock is what makes `MAX(ID)+1` safe. This only works when **every write goes to one
  server** (see [MySQL and MariaDB](mysql-mariadb.md#11-one-writer)).
- **Transactions.** `begin()` sends `BEGIN WORK`, `commit()` `COMMIT`, `rollback()` `ROLLBACK`.
- **Schema.** The generated schema has no `ENGINE=` clause; tables use the server's default engine (InnoDB on
  current MySQL and MariaDB).

### 1.5 PostgreSQL driver (`eZPostgreSQLDB`)

- **Connection.** `pg_pconnect( "host=<Server> dbname='<Database>' user='<User>' password='<Password>'" )`: a
  persistent connection per PHP worker. `Server` is inserted as it is, so it may carry more libpq keywords, for
  example `Server=10.0.0.40 port=6432`; `Port` is not used. Since 2.4.0.8 the database name, user and password are
  quoted (they may contain spaces and quotes), and a persistent connection left inside a transaction by an earlier
  request is rolled back first.
- **Escaping.** Since 2.4.0.8 `escapeString()` uses `pg_escape_string()`: a quote becomes `''`, a backslash stays,
  which is correct with PostgreSQL's default `standard_conforming_strings = on`. Older versions wrote `\'`, which
  broke every statement with an apostrophe in a value.
- **SQL dialect.** Every driver has `limitSQL( $limit, $offset )`, returning `LIMIT <count> OFFSET <offset>`
  (valid on PostgreSQL, MySQL/MariaDB and SQLite); the `Limit`/`Offset` parameters and the nine module queries that
  built MySQL-only `LIMIT <offset>, <count>` (articles, products, vouchers, bugs, quizzes) use it since 2.4.0.8. Four
  queries that selected ungrouped columns or ordered a `SELECT DISTINCT` by an unselected column were corrected in
  the same release.
- **Empty strings as numbers.** When PostgreSQL refuses `''` where a number is expected (`WHERE ID=''`, which MySQL
  reads as 0), the driver replaces that one literal, at the position PostgreSQL reports, with `'0'` and runs the
  statement again. Inside a transaction such statements run under a savepoint, so the transaction survives.
- **Locks.** `lock()` sends `LOCK TABLE <table>` (valid only inside a transaction block); `unlock()` does nothing.
- **Errors.** The last error is kept in `$db->Error`; it is printed only with `DebugOutput=enabled`.
- **Schema and data.** `bin/shell/db-generate.sh --postgresql` builds a schema from `kernel/*/sql/postgresql/`,
  which since 2.4.0.8 is generated from the MySQL files with `bin/shell/php/mysqltopostgresql.php`;
  `update/scripts/publish_postgresql.sql` is a historical copy. Default content ships for every engine:
  `update/database/content/default/data_mysql.sql`, `data_sqlite.sql` and `data_postgresql.sql`.

The tests (`vendor/bin/phpunit`, see `tests/README.md`) cover SQLite, MySQL/MariaDB and PostgreSQL; they pass on
SQLite 3, MariaDB 10.11 and PostgreSQL 19. Running PostgreSQL clustered is set out in [PostgreSQL](postgresql.md).

### 1.6 Schema generation

`bin/shell/db-generate.sh [--sqlite|--mysql|--postgresql|--informix|--all]` concatenates every module's
`kernel/<module>/sql/<engine>/*.sql` into `update/generated/publish_<engine>.sql` (the folder is ignored by git;
generate it from the release you install). Upgrade scripts between historical versions are in
`update/database/schema/mysql/`.

---

## 2. Sessions

Exponential Basic keeps its own sessions in the database, not in PHP's session files
(`kernel/ezsession/classes/ezsession.php`; PHP's `session_start()` is not called on the user site).

| Item | Value |
|---|---|
| Tables | `eZSession_Session` (ID, Hash, Created, LastAccessed), `eZSession_SessionVariable` (ID, SessionID, Name, Value, GroupName) |
| Cookie | `eZSessionCookie`, a 32-character hash, path `/`, lifetime 40 days (3,456,000 s), no domain attribute, so the user site and the admin host each have their own |
| Auto login | cookie `eZUser_AutoCookieLogin` when the visitor asked to be remembered |
| Start | lazy since 2.4.0.5: a visitor without a cookie gets a session object that is **not stored**; the first `setVariable()` (sign-in, poll vote, preference, basket) stores it and sets the cookie |
| Force start | `site.ini [Session] ForceStart=enabled` stores a session for every visitor (the behavior before 2.4.0.5) |
| Expiry | `eZSession::cleanup( $maxIdle = 48 )` deletes sessions idle for more than 48 hours, with their variables |
| Cleanup trigger | one new session in a thousand runs `cleanup()`; `kernel/ezsession/admin/cron.php` runs it on demand |

Consequences for a cluster:

- **Sessions live where the database lives.** With one shared database (MySQL/MariaDB), a visitor can move between
  nodes freely. With one SQLite file per node, a visitor's session exists on one node only; the load balancer must
  keep them there (see [Sessions and caching](sessions-and-caching.md)).
- **Anonymous visitors cause no writes** unless they do something that stores a session variable. Crawlers no
  longer create rows.

### 2.1 Carts

`kernel/eztrade/classes/ezcart.php` binds a cart to the session ID. `eZCart::setSession()` stores the session
before a cart is stored; `getBySession()` returns no cart for a session that is not stored, so carts never share an
empty session ID. A cart is lost when its session is lost (session expiry, or a failover to a node with another
database).

---

## 3. Page statistics

- `site.ini [eZStatsMain] StoreStats=enabled` turns statistics on for the web kernel.
- `site.ini [eZStatsMain] PageStatistics=enabled` (since 2.4.0.5) is checked by `eZPageView::store()`, the one
  place every page view is written: page requests, the `/stats/store/.../1x1.gif` tracker, ad and tip clicks and
  file downloads. `PageStatistics=disabled` stops new rows; stored statistics stay.
- With statistics on, **every page view is a database write** into the `eZStats_*` tables. On SQLite this means
  one write transaction per page view; on a replicated database, one replicated row per page view. For a busy site
  on SQLite, or when statistics come from a web analytics tool anyway, disable it.
- `kernel/ezstats/admin/cron.php` moves page-view data between the statistics tables for the admin reports.

---

## 4. Caches

All caches are plain files on the local disk of the node that wrote them. None of them is coordinated between
nodes.

| Cache | Location | Written | Invalidated |
|---|---|---|---|
| Site page cache | `var/cache/classes/site-<md5(REQUEST_URI)>.php` | `site.ini [site] SiteCache=enabled` (default `disabled`), only GET/HEAD of an existing module, status 200, anonymous visitors without a session, no cookie set; never for `forum`, `user`, `trade`, `error`, `poll` or POST | after `SiteCacheTimeout` minutes (default 120); one store in a hundred sweeps up to 5,000 expired files |
| Module view caches | `var/cache/<module>/cache/` and `var/cache/<module>/user/cache/` (articles, trade, calendar, newsfeed, group event calendar, poll, link, forum, quiz); code naming `kernel/<module>/cache/` is mapped there by `eZPBFile::mapPath()` | `[eZArticleMain] PageCaching=enabled` and the same key in `[eZForumMain]`, `[eZLinkMain]`, `[eZNewsFeedMain]`, `[eZPollMain]`, `[eZQuizMain]`, `[eZTradeMain]` | deleted by the admin code when content is edited (for example `eZArticleTool` and `eZProductTool`); since 2.4.0.8 also after `[ModuleCache] TTL` seconds, and on every node when the generation stamp in `eZModuleCache_Generation` changes |
| INI cache | `var/cache/ini/`, `var/cache/classes/ini*` | on first read of a settings file | when the settings file is newer |
| Code page and other class caches | `var/cache/codepages/`, `var/cache/<module>/` | on demand | by clearing the folder |
| Image variations | `var/site/storage/ezimagecatalogue/variations/` | the first time a size is requested (ImageMagick `convert`, `site.ini [classes] ImageConversionProgram`) | when the image is deleted; the rows are in `eZImageCatalogue_ImageVariation` |

The module view caches are the most important cluster fact in this table. Since 2.4.0.8 they expire after
`[ModuleCache] TTL` seconds (default 3600, 0 = no limit), and with `[ModuleCache] ClusterInvalidation=enabled` (the
default) a request that removes a module view cache file raises a generation stamp in the database table
`eZModuleCache_Generation`. Every node, the editing one included, compares the stamp with the one it saw last
(`var/cache/modulecache-generation`) at the start of each web request and, when it changed, removes all its module
view cache files and its site page cache files. The cost is one single-row `SELECT` per request. Module readers
reach the files through `eZPBFile::file_exists()` and `eZModuleCache::resolve()`, so the TTL applies to every one of
them; files that versions before the move to `var/cache/` left in `kernel/<module>/cache/` are no longer read and
can be removed. Before 2.4.0.8 the caches never expired and were removed only where the edit happened. See
[Sessions and caching](sessions-and-caching.md#3-module-view-caches-across-nodes).

### 4.1 HTTP cache headers

Since 2.4.0.5 the web kernel sends its cache headers after the page is rendered
(`ezpbKernelWeb::sendSessionCacheHeaders()`, using `visitorHasSession()` since 2.4.0.7):

- A visitor who is signed in, carries `eZSessionCookie` or `eZUser_AutoCookieLogin`, or got a session during this
  request: `Cache-Control: private, no-cache, must-revalidate`.
- An anonymous GET or HEAD **without a query string** that answered 200 and set no cookie or `Location`:
  `Cache-Control: public, max-age=<AnonymousCacheMaxAge>`, an `Expires` header and `Vary: Cookie`.
- `site.ini [site] AnonymousCacheMaxAge=180` (seconds) is the default; `0` keeps `no-cache` for everyone.

A front cache (Varnish, nginx `proxy_cache`, a CDN) can therefore cache anonymous pages safely, provided it
honors `Cache-Control` and `Vary: Cookie` and bypasses the cache when either cookie is present.

---

## 5. Directory layout and who writes where

| Path | Contents | Written at run time | Cluster placement |
|---|---|---|---|
| `kernel/`, `lib/`, `design/`, `settings/*.ini`, `vendor/` | code, templates, default settings | no | deployed identically to every node |
| `var/cache/<module>/cache/`, `var/cache/<module>/user/cache/` | module view caches | yes | local to each node |
| `settings/override/` | site settings, credentials | no | per site; may differ per node (database host) |
| `var/site/storage/` | uploaded images, files and media, image variations | yes (admin uploads, variations) | **shared** between nodes (NFS or sync) |
| `var/site/db/` | SQLite database files and their `-wal`, `-shm` | yes, every write | **local** to each node, never on NFS |
| `var/site/import/`, `var/site/export/` | import sources, export feeds | by import/export tools | node where the tool runs |
| `var/cache/` | page, INI and class caches | yes | local |
| `var/log/` | `error.log` and `error_reports_<date>.log` (`site.ini [site] LogDir`, `LogFileName`) | yes | local, shipped to a log host |
| `var/autoload/` | generated class maps | at deploy | deployed with the code or generated on each node |
| `var/tmp/` | temporary files | yes | local |
| `config.php` | optional bootstrap hook loaded by `autoload.php` (time zone, request filters such as a request shield) | no | deployed with the code |

## 6. Concurrency and file locking

- Exponential Basic takes **no file locks of its own** (`flock()` is not used by the kernel). Cache and page-cache
  files are written in place with `fopen( ..., "w+" )`; on one node a reader can, rarely, see a partly written
  cache file. Uploaded files are moved into place with `move_uploaded_file()` or `copy()`; image variations are
  written by `convert` directly to their final name.
- All locking that protects data is done by the database: SQLite's database lock, MySQL's `LOCK TABLES`,
  PostgreSQL's `LOCK TABLE` inside a transaction.
- The only correctness rule that follows: **exactly one database accepts writes for a site at any time**.

## 7. Scheduled jobs

Each module may ship `kernel/<module>/admin/cron.php` or `user/cron.php` (article, bug, bulk mail, file manager,
news feed, session, statistics, trade). They are run from the site root, for example:

```sh
cd /var/www/example.com && php kernel/ezsession/admin/cron.php
```

See [CRONJOBS](../CRONJOBS.md) for the list and [Operations](operations.md#4-scheduled-jobs-in-a-cluster) for where
to run them in a cluster.

## Related

- [Clustering index](README.md)
- [Overview and decision guide](overview.md)
- [SQLite in a cluster](sqlite.md)
- [MySQL and MariaDB](mysql-mariadb.md)
