# Clustering overview and decision guide

**Scope.** Why you would run Exponential Basic on more than one server, the topologies that work, what must be
shared between nodes and what must stay local, and a decision guide that leads to one of the configurations
documented in the other pages. Read this first.

**Prerequisite.** [Runtime reference](runtime-reference.md) for the facts about Exponential Basic's database,
session and cache behavior that the rules below come from.

---

## 1. Why cluster

There are four honest reasons, and they lead to different designs:

| Goal | What it needs | Typical topology |
|---|---|---|
| **Survive the loss of a server** (availability) | a second node that can serve the site within minutes or seconds | active/passive |
| **Survive the loss of data** (durability) | copies of the database and the uploaded files on other machines, restorable to a point in time | any, plus backups and replication |
| **Serve more traffic** (capacity) | more PHP workers than one machine has | active/active with a shared database |
| **Change things without downtime** (maintainability) | a node that can be drained while the other serves | active/passive or active/active |

Exponential Basic is light: a single modern server with PHP-FPM and OPcache serves hundreds of uncached page views
per second for a typical site, and a front cache serves anonymous pages almost for free. Most sites cluster for
availability and maintainability, not for capacity. Design for the goal you have.

A cluster is not a backup. Replication copies mistakes (a deleted article, a bad import) to every node within
seconds. Backups with history are a separate requirement in every topology (see [Operations](operations.md)).

## 2. The moving parts

```
                 visitors
                    |
             +--------------+
             | load balancer |   HAProxy or nginx, health checks, TLS
             +--------------+
               |          |
        +---------+   +---------+
        |  web1   |   |  web2   |   PHP-FPM + web server, the same code
        +---------+   +---------+
          |   |         |   |
          |   +----+----+   |
          |        |        |
          |   shared files  |   var/site/storage on NFS (or synced)
          |                 |
        database: one of
          a) SQLite file per node (var/site/db/, local disk)
          b) one MySQL/MariaDB primary (+ replica), reached by every node
```

Each part has one job:

- The **load balancer** decides which node gets a request, notices a dead node and stops sending to it.
- The **nodes** run identical code and settings (apart from a few node-specific values such as the database
  address).
- The **database** holds content, users, sessions, carts and statistics.
- The **shared file store** holds uploaded images, files and media.
- **Local disk** on each node holds caches, logs and, with SQLite, the database itself.

## 3. Topologies

### 3.1 Single node

One server runs everything. Simplest to operate and to reason about. Add off-site backups (for SQLite: continuous
replication with Litestream, see [SQLite](sqlite.md#4-replication-with-litestream)) and you already have durability.
Availability is limited to how fast you can rebuild the server or restore it elsewhere.

### 3.2 Active/passive (primary with a backup node)

Two nodes are configured to serve the site. The load balancer sends **all** traffic to the primary; the second
node is a `backup` server that receives traffic only when the primary fails its health checks.

- Works with **per-node SQLite**: each node has its own database file. On failover, visitors see the backup node's
  data, which is the same only if the content is the same on both (a seeded, read-mostly site, or a database
  restored from replication). Sessions and carts on the failed node are not on the backup.
- Works with **one shared MySQL/MariaDB database**: failover is invisible to visitors except for in-flight requests.
- Uploaded files must be shared (NFS) or synced, or the backup node shows broken images for recent uploads.
- Code deploys can drain one node at a time.

This is the recommended topology for most Exponential Basic sites.

### 3.3 Active/active

Both nodes receive traffic at the same time.

- **Requires one shared database** (MySQL/MariaDB). With a SQLite file per node, two visitors would write to two
  different databases; content, users and orders would diverge and can never be merged (IDs collide, see
  [Runtime reference](runtime-reference.md#13-sqlite-driver-ezsqlite3db)). The only exception is a site whose
  database is never written by visitors or editors, which is rare: sessions, carts, poll votes and statistics are
  writes.
- **Requires shared uploaded files.**
- **Module view caches follow edits on every node** since 2.4.0.8: an edit raises a generation stamp in the shared
  database and each node clears its own copies at its next request
  (see [Sessions and caching](sessions-and-caching.md#3-module-view-caches-across-nodes)).
- Sticky sessions are optional with a shared database, but they keep each visitor on warm caches.

### 3.4 Read-scaling with replicas

Exponential Basic sends every query to the one database connection it opens; it has no read/write split. Read
replicas therefore serve as **standbys and backup sources**, not as read capacity. See
[MySQL and MariaDB](mysql-mariadb.md#12-no-readwrite-split).

## 4. What is shared and what stays local

This table is the core of every design. The reasons are in the linked pages.

| Data | Shared or local | Why |
|---|---|---|
| Code (`kernel/`, `lib/`, `design/`, `vendor/`, default `settings/`) | identical copy on each node | deployed atomically; never on NFS (slow, and a stalled mount stops every request) |
| Site settings (`settings/override/`) | identical except node-specific values | deployed with the code, secrets kept out of version control |
| Uploaded files (`var/site/storage/`) | **shared** | an image uploaded on one node must exist on every node |
| MySQL/MariaDB database | **shared** (one primary) | one source of truth; one writer |
| SQLite database (`var/site/db/`) | **local**, one file per node | SQLite's locking does not work across machines |
| Sessions | wherever the database is | stored in the database tables `eZSession_*` |
| Page cache (`var/cache/classes/site-*.php`) | local | cheap to rebuild, high churn, expires by time |
| Module view caches (`var/cache/<module>/cache/`) | local | rebuilt on demand; expire after `[ModuleCache] TTL`; cleared on every node after an edit (2.4.0.8) |
| INI and class caches (`var/cache/`) | local | rebuilt on demand |
| Logs (`var/log/`) | local, shipped to a central log host | concurrent appends over NFS interleave and slow every request |
| Temporary files (`var/tmp/`) | local | |

**The one rule above all:** a SQLite database file, its `-wal` and its `-shm` are never on NFS or any other network
file system. See [SQLite](sqlite.md#2-never-over-nfs).

## 5. Decision guide

Answer the questions in order.

1. **Do visitors or editors change data on the site?**
   Almost always yes: sign-ins, carts, orders, forum posts, poll votes, statistics, admin edits.
   - If no (a static brochure whose database is seeded and never written): per-node SQLite, active/active is
     possible with sticky sessions. Go to [SQLite](sqlite.md).
   - If yes, continue.
2. **Is it acceptable that a failover loses open sessions and carts, and shows the backup node's copy of the data?**
   - Yes, and the content changes rarely (a demo, a small site edited by one person, where a restore or re-seed of
     the backup node after edits is acceptable): **active/passive with per-node SQLite**, the primary's database
     replicated off-site with Litestream. Go to [Single node to two nodes](single-to-two-nodes.md) and
     [SQLite](sqlite.md).
   - No: you need **one shared database**. Continue.
3. **Shared database: which engine?**
   - **MySQL or MariaDB** is the supported shared engine. Go to [MySQL and MariaDB](mysql-mariadb.md).
   - PostgreSQL needs the preparation described in [PostgreSQL](postgresql.md) first.
4. **Does one node have enough capacity for the peak?**
   - Yes: **active/passive** with the shared database. Simplest failover, warm caches on one node, editors and
     visitors on the same node.
   - No: **active/active** with the shared database, shared files, a cache invalidation plan and, ideally, a front
     cache for anonymous pages first (it is usually cheaper than another node). Go to
     [Sessions and caching](sessions-and-caching.md).
5. **How many places must the data survive?** At least: the live database, one replica or continuous replication
   on another machine, and dated backups off-site. Go to [Operations](operations.md).

### Quick matrix

| Requirement | Single node + Litestream | Active/passive, SQLite per node | Active/passive, shared MariaDB | Active/active, shared MariaDB |
|---|---|---|---|---|
| Survives node loss | restore (minutes to hours) | yes, with the backup's data | yes | yes |
| Sessions and carts survive failover | n/a | no | yes | yes |
| Editors' changes visible on every node | n/a | no (re-seed or restore) | yes | yes, with cache plan |
| Number of database servers | 0 | 0 | 1-2 | 1-2 |
| Shared file store | no | yes (or sync) | yes | yes |
| Operational effort | low | low | medium | medium-high |

## 6. A reference two-node deployment

The configuration the other pages use as their worked example:

| Role | Host (example) | Address |
|---|---|---|
| Load balancer (HAProxy) | lb1.example.com | 203.0.113.10 public, 10.0.0.10 private |
| Primary node | web1.example.com | 10.0.0.11 |
| Backup node | web2.example.com | 10.0.0.12 |
| Database primary (when shared) | db1.example.com | 10.0.0.21 |
| Database replica (when shared) | db2.example.com | 10.0.0.22 |
| NFS server for `var/site/storage` | nfs1.example.com | 10.0.0.31 |
| Backup target (object storage or SFTP) | backup.example.com | 10.0.0.41 |

The private addresses are on a private network or an encrypted mesh (WireGuard); nothing but the load balancer's
HTTP and HTTPS ports is reachable from the internet.

In this arrangement, a production demo of Exponential Basic runs active/passive: HAProxy sends traffic to the
primary node, the second node is a `backup` server, both nodes check health through an endpoint their front web
server answers itself, each node keeps its own SQLite file, code is pushed from the primary to the backup with a
drained, atomic sync that leaves node-specific files alone, and `var/site/storage` moves to a shared NFS export while
caches, logs and SQLite stay on local disk. The pages that follow describe each of those pieces in general terms.

## Related

- [Clustering index](README.md)
- [Single node to two nodes](single-to-two-nodes.md)
- [Load balancers](load-balancers.md)
- [Glossary](glossary.md)
