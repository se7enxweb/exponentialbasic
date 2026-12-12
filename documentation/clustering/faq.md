# Clustering FAQ

**Scope.** Short answers to the questions asked most often about running Exponential Basic on more than one server,
each with a link to the page that explains it in full.

---

**Do I need a cluster?**
Only for availability during a server loss or for maintenance without downtime, in most cases. One server with a
front cache and continuous off-site replication of the database covers most sites. See
[Overview, section 1](overview.md#1-why-cluster).

**Which database should a clustered site use?**
SQLite with one file per node for active/passive sites that accept losing sessions and carts on failover;
MySQL or MariaDB with one primary for everything else. See the [decision guide](overview.md#5-decision-guide).

**Can two nodes share one SQLite file over NFS?**
No. SQLite's locks and its WAL shared memory do not work across machines; the result is corruption. See
[SQLite, section 2](sqlite.md#2-never-over-nfs).

**Can I run active/active with SQLite?**
Only if the database is never written, which is rare: sign-ins, carts, polls and statistics all write. Otherwise
the nodes' data diverges and cannot be merged.

**Is Litestream a cluster?**
No. It is continuous backup with point-in-time restore. The replica is not a live database. See
[SQLite, section 4](sqlite.md#4-replication-with-litestream).

**Does Exponential Basic support MySQL read replicas?**
Replicas work as standbys and backup sources. Exponential Basic sends every query to one connection and reads its
own writes, so reads are not split. See [MySQL and MariaDB, section 1.2](mysql-mariadb.md#12-no-readwrite-split).

**Can I use Galera (MariaDB Cluster) in multi-primary mode?**
No. Exponential Basic uses `LOCK TABLES` and `MAX(ID)+1` IDs, which need a single writer. See
[MySQL and MariaDB, section 1.1](mysql-mariadb.md#11-one-writer).

**How do I set a MySQL port other than 3306?**
Since 2.4.0.8 set `Port` in `settings/override/site.ini.append` (or write `Server=host:port`) with a TCP host such
as `Server=127.0.0.1`; with `Server=localhost` mysqli uses the socket (`MySQLSocket`). Older versions ignore `Port`
and need `mysqli.default_port` in the site's PHP configuration. See
[MySQL and MariaDB, section 1.3](mysql-mariadb.md#13-reaching-the-writer).

**Does Exponential Basic run on PostgreSQL?**
Yes, since 2.4.0.8, with the server's default settings: the driver, schema and default content ship, and the tests
run on PostgreSQL. Older versions need the fixes listed in [PostgreSQL, section 2](postgresql.md#2-postgresql-fixes-in-2408).

**Where are sessions stored? Can I use Redis or Valkey?**
In the database (`eZSession_Session`, `eZSession_SessionVariable`). There is no setting for another store; with a
shared database none is needed. See [Sessions and caching](sessions-and-caching.md#1-sessions).

**Do I need sticky sessions?**
Only with per-node SQLite in active/active. Stick on `eZSessionCookie`. See
[Load balancers, section 6](load-balancers.md#6-sticky-sessions).

**Can a CDN or Varnish cache Exponential Basic pages?**
Yes, anonymous pages: since 2.4.0.5 they are sent with `Cache-Control: public, max-age=180` and `Vary: Cookie`.
Bypass the cache when `eZSessionCookie` or `eZUser_AutoCookieLogin` is present. See
[Sessions and caching, section 5](sessions-and-caching.md#5-front-caches-and-cdns).

**Why does another node show an old article after an edit?**
Before 2.4.0.8 module view caches were deleted only on the node where the edit happened. Since 2.4.0.8 an edit
raises a generation stamp in the database and every node clears its own copies at its next request
(`[ModuleCache] ClusterInvalidation`), and cache files expire after `[ModuleCache] TTL`. See
[Sessions and caching, section 3](sessions-and-caching.md#3-module-view-caches-across-nodes).

**What goes on NFS?**
`var/site/storage` only. Never the database, caches, logs or code. See
[Shared files over NFS, section 1](shared-files-nfs.md#1-what-goes-on-the-share).

**Hard or soft NFS mounts?**
Soft keeps the site answering (with broken images) when the NFS server fails; hard keeps uploads safe but hangs the
site. Decide per site. See [Shared files over NFS, section 5.2](shared-files-nfs.md#52-hard-or-soft).

**How do I deploy without downtime?**
Drain one node, deploy an atomic release, probe it, return it, next node. See [Deploying code](deploying-code.md).

**Where do cron jobs run?**
Jobs that send mail or import data run on exactly one node, the one that serves the site. See
[Operations, section 4](operations.md#4-scheduled-jobs-in-a-cluster).

**How often should I test failover and restores?**
Failover every quarter, restores every quarter, database switchover twice a year. See
[Long-term maintenance, section 7](long-term-maintenance.md#7-test-strategies-for-cluster-setups).

**Exponential Basic was formerly eZ publish 2. Does old clustering advice for that product apply?**
Only in part. Exponential Basic 2.4 has a new SQLite driver, lazy sessions, cache headers and page cache fixes that
change the picture. Trust these pages and the code over older material.
