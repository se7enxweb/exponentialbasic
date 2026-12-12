# Exponential Basic clustering documentation

**Scope.** The index of everything about running Exponential Basic on more than one server: architecture, the
database choices (SQLite, MySQL/MariaDB, PostgreSQL), shared files, load balancing, sessions and caches,
deployment, operations, disaster recovery and long-term maintenance. Every page states its own scope at the top.

**Applies to:** Exponential Basic 2.4 (verified against 2.4.0.8). Statements about the application's behavior name
the file or setting they come from, so they can be re-checked against any later release.

---

## Reading order

New to clustering Exponential Basic? Read the first three pages in order, then the pages for the choices you made.

| # | Page | Scope |
|---|---|---|
| 1 | [Overview and decision guide](overview.md) | why cluster, topologies, what is shared and what stays local, the decision guide |
| 2 | [Runtime reference](runtime-reference.md) | how Exponential Basic uses databases, sessions, caches, statistics, cron jobs and directories, read from the code |
| 3 | [Single node to two nodes](single-to-two-nodes.md) | the complete step-by-step procedure to an active/passive pair |
| 4 | [Load balancers](load-balancers.md) | HAProxy and nginx: health checks, fall/rise, backup servers, never-empty pools, draining, sticky sessions |
| 5 | [SQLite in a cluster](sqlite.md) | when SQLite fits, why never over NFS, per-node files, Litestream replication and restore, WAL and integrity |
| 6 | [Shared files over NFS](shared-files-nfs.md) | what goes on NFS, exports and mount options, uid mapping, failure modes, alternatives |
| 7 | [MySQL and MariaDB](mysql-mariadb.md) | one writer, GTID replication, ProxySQL/HAProxy routing, `read_only` fencing, failover, split brain, migration from SQLite, backups |
| 8 | [PostgreSQL](postgresql.md) | what ships, the changes for production use, streaming replication, Patroni and etcd, PgBouncer, migration |
| 9 | [Sessions and caching](sessions-and-caching.md) | sessions per topology, page and module caches across nodes, front caches and CDNs |
| 10 | [Deploying code](deploying-code.md) | atomic releases, node-specific files, rolling deploys, OPcache, schema changes, rollbacks, drift |
| 11 | [Operations](operations.md) | monitoring, logs, scheduled jobs, backups, restore drills, capacity planning, security |
| 12 | [Disaster recovery](disaster-recovery.md) | runbooks: node lost, database primary lost, NFS lost, load balancer lost, split brain, data deleted, site lost |
| 13 | [Long-term maintenance](long-term-maintenance.md) | versioning and upgrades, PHP strategy, dependencies, data migrations, documentation, test strategies |
| 14 | [Troubleshooting](troubleshooting.md) | symptoms, causes and checks |
| 15 | [FAQ](faq.md) | short answers with links |
| 16 | [Glossary](glossary.md) | the terms used in these pages |

## By task

| I want to ... | Read |
|---|---|
| decide whether and how to cluster | [Overview](overview.md#5-decision-guide) |
| add a second server | [Single node to two nodes](single-to-two-nodes.md) |
| back up a SQLite site continuously | [SQLite, section 4](sqlite.md#4-replication-with-litestream) |
| move from SQLite to MariaDB | [MySQL and MariaDB, section 8](mysql-mariadb.md#8-migrating-from-sqlite) |
| put a CDN in front | [Sessions and caching, section 5](sessions-and-caching.md#5-front-caches-and-cdns) |
| deploy without downtime | [Deploying code](deploying-code.md#5-a-rolling-deploy-step-by-step) |
| recover from an outage | [Disaster recovery](disaster-recovery.md) |

## The rules that matter most

1. Exactly one database accepts writes for a site at any time.
2. A SQLite database file is never on NFS or any network file system.
3. Only `var/site/storage` is shared between nodes; caches, logs, sessions files and SQLite stay local.
4. Health checks that route traffic must not fail on every node at once; keep a floor.
5. Code reaches every node from one source, atomically, one node at a time.
6. A backup is proven only by a restore.

## Related documentation

- [Project](../PROJECT.md), [Features](../FEATURES.md), [Modules](../MODULES.md), [Cron jobs](../CRONJOBS.md),
  [Compatibility](../COMPATIBILITY.md)
- Release notes: [doc/changelogs](../../doc/changelogs/)
