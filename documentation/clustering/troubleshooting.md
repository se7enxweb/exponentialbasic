# Troubleshooting a clustered Exponential Basic site

**Scope.** Symptoms seen on clustered Exponential Basic sites, their usual causes and the checks that tell them
apart, ordered from what visitors notice to what only operators see.

**First question for every symptom:** *which node served the failing request?* The load balancer's log says so.
Then reproduce on that node directly:

```sh
curl -s -D - -o /dev/null --resolve www.example.com:443:10.0.0.11 https://www.example.com/the/page
```

---

## Visitors

| Symptom | Likely causes | Checks and fixes |
|---|---|---|
| Signed out at random | active/active with per-node SQLite and no stickiness; a failover; the load balancer sticks on a cookie the site does not set | stick on `eZSessionCookie` ([Load balancers](load-balancers.md#6-sticky-sessions)); check the backend's server history for failovers |
| Cart empties | same as above (carts are bound to the session); session cleaned after 48 h idle | as above |
| Signed-in visitor sees the anonymous page (login box) | a front cache ignoring `eZSessionCookie`; a site older than 2.4.0.7 with `SiteCache=enabled` | bypass the cache on the two session cookies ([Sessions and caching](sessions-and-caching.md#52-rules-for-the-front-cache)); upgrade |
| Old article text on some reloads | module view caches stale on another node (before 2.4.0.8, or `[ModuleCache] ClusterInvalidation=disabled`); page cache on one node | [Sessions and caching, section 3](sessions-and-caching.md#3-module-view-caches-across-nodes); on the stale node clear `var/cache/*/cache/*`, `var/cache/*/user/cache/*` and `var/cache/classes/site-*.php` |
| Image broken on one node only | storage not shared, or the share not mounted there | marker file on that node; `ls -l var/site/storage/ezimagecatalogue/<file>` on each node |
| Image broken for a minute after upload, then fine | NFS directory attribute cache on the other node | expected (up to about 60 s); open by name revalidates |
| All images broken, pages fine | NFS server down with `soft` mounts | [Disaster recovery, section 5](disaster-recovery.md#5-nfs-server-lost) |
| Whole site hangs | NFS down with `hard` mounts; database unreachable (each request waits up to about 20 s of driver retries); PHP-FPM pool exhausted | `ps -eo stat,cmd \| grep '^D'`; database reachability from the node; FPM status page |
| 503 from the load balancer | every server DOWN: real outage, or checks failing together under load | stats page; if nodes answer directly, the check is too strict or depends on PHP ([Load balancers](load-balancers.md#22-the-correlated-failure-trap)); add the floor |
| Page says "Couldn't connect to database" | database down or unreachable; wrong `Server`; mysqli connecting to the wrong port or socket | from the node: `mariadb -h <Server> -P <Port> -u <User> -p` or `psql`; check `Port` and `MySQLSocket` in `site.ini` (since 2.4.0.8; before that `mysqli.default_port`/`default_socket`) ([Runtime reference](runtime-reference.md#14-mysql-and-mariadb-driver-ezmysqldb)) |
| Page says "Database not available" (503) on an SQLite site | the SQLite file is missing: wrong `DatabaseSQLitePath`/`DatabaseSQLiteFile`, or the directory is not mounted (since 2.4.0.8 the driver no longer creates an empty database) | the PHP error log names the full path; `ls -l` it; set `DatabaseSQLiteCreate=enabled` only to create a new database on purpose |
| Garbled accented characters after a migration | connection, table and locale character sets disagree | [MySQL and MariaDB, section 1.4](mysql-mariadb.md#14-character-set) |

## Writes

| Symptom | Likely causes | Checks and fixes |
|---|---|---|
| `database is locked` in `var/log/`, slow form posts (SQLite) | a long write transaction (import, export), an external `sqlite3` shell inside `BEGIN`, page statistics on a busy site | `fuser var/site/db/site.db`; disable `PageStatistics`; run heavy jobs at quiet hours |
| `ERROR 1290 ... --read-only` (MySQL) | writes reaching a replica or a fenced old primary | proxy configuration; which server has `read_only=0` |
| Inserts fail with `LOCK TABLES` or access denied | application user lacks `LOCK TABLES` | grant it ([MySQL and MariaDB, section 2.3](mysql-mariadb.md#23-users)) |
| Duplicate key errors on insert | two writable databases (split brain), or rows copied between nodes' SQLite files | stop writes; [Disaster recovery, section 7](disaster-recovery.md#7-split-brain) |
| PostgreSQL: errors on texts with apostrophes, on paged lists, `invalid input syntax for type integer: ""` | a site older than 2.4.0.8 | upgrade; [PostgreSQL, section 2](postgresql.md#2-postgresql-fixes-in-2408) |
| Upload fails with permission denied on one node | uid differs, no squash, ACL lost in a copy | [Shared files over NFS, section 4](shared-files-nfs.md#4-ownership-and-uid-mapping) |

## Operations

| Symptom | Likely causes | Checks and fixes |
|---|---|---|
| `site.db-wal` keeps growing | a reader holds an old snapshot; Litestream cannot reach its target | Litestream log; `fuser`; long-running PHP or CLI processes |
| Litestream verify fails | target unreachable, credentials expired, disk full on target | run the restore by hand and read the error |
| Replication lag grows (MySQL) | a long transaction or large `ALTER` on the primary; replica disk slow | `SHOW PROCESSLIST` on both; `SHOW SLAVE STATUS` |
| Nodes run different code | someone edited a file on a node; a deploy stopped half-way | drift check ([Deploying code](deploying-code.md#9-drift-detection)); redeploy from the source |
| Settings change not visible on one node | INI cache, OPcache with `validate_timestamps=0` | clear `var/cache/ini/`, reload PHP-FPM |
| Bulk mails sent twice | the mail job runs on two nodes | [Operations, section 4](operations.md#4-scheduled-jobs-in-a-cluster) |
| Session table grows without limit | site older than 2.4.0.5; `ForceStart=enabled` | upgrade; run the session cron; keep `ForceStart` disabled |
| Page cache directory grows without limit | site older than 2.4.0.5 with `SiteCache=enabled` | upgrade (expired files are swept since); remove `var/cache/classes/site-*.php` |
| Statistics show the load balancer's address for every visitor | nodes do not take the client address from the PROXY header or `X-Forwarded-For` | real IP configuration on each node's web server |
| A drained node never comes back | maintenance state kept by a server-state file; a drain script that failed before `ready` | stats page; `set server ... state ready` |

## Collecting information for a report

- Exponential Basic version (`lib/version.php`), PHP version, database engine and version, OS.
- The topology (nodes, load balancer, database model, storage model).
- The request: URL, time, node (load balancer log), response status.
- `var/log/` entries around the time, from that node.
- For database problems: the engine's error log and, for SQLite, `PRAGMA quick_check`.

## Related

- [Disaster recovery](disaster-recovery.md)
- [FAQ](faq.md)
- [Clustering index](README.md)
