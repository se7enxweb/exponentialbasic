# Glossary

**Scope.** The terms used across the clustering documentation, with the meaning they have in these pages.

---

| Term | Meaning |
|---|---|
| **Active/active** | Several nodes serve traffic at the same time. |
| **Active/passive** | One node serves; another stands by and takes over when the first fails. |
| **Asynchronous replication** | The primary confirms a commit before any replica has it; a failover can lose the last transactions. |
| **Atomic release** | A deploy after which a node runs entirely the old or entirely the new code, never a mix. |
| **Backup server** | (HAProxy) A server that receives traffic only when no regular server is UP. |
| **Backup API** | SQLite's online, page-by-page copy of a live database (`.backup`), consistent without stopping writers. |
| **Busy timeout** | How long a SQLite connection waits for a lock before returning `SQLITE_BUSY`; 30 s in Exponential Basic. |
| **Checkpoint** | (SQLite WAL) Copying committed pages from the `-wal` file into the database file. |
| **Close-to-open consistency** | NFS guarantee that a file opened after another client closed it shows that client's writes. |
| **Contract** | The last step of a schema change: removing what the old code needed, after no node runs it. |
| **Drain** | Stopping new traffic to a server while existing visitors finish. |
| **Drift** | Differences in code between nodes that should be identical. |
| **etcd** | A distributed key-value store with consensus, used by Patroni to hold the leader key. |
| **Expand** | The first step of a schema change: adding only what the new code needs, compatible with the old code. |
| **`fall` / `rise`** | (HAProxy) Consecutive failed / successful checks before a server is marked DOWN / UP. |
| **Fencing** | Making sure a former primary can no longer write before another is promoted (`read_only`, power off, firewall). |
| **Floor** | A last-resort backup server that keeps a backend from being empty while a node still accepts connections. |
| **Front cache** | A cache in front of the application (nginx `proxy_cache`, Varnish, a CDN) that serves anonymous pages. |
| **GTID** | Global transaction identifier in MySQL/MariaDB replication; lets replicas follow a new primary without binlog positions. |
| **Health check** | A request the load balancer sends to decide whether a node gets traffic. |
| **Last-server rule** | A server may leave a backend only while every other server of that backend is UP and answering. |
| **Lease** | (NFSv4) A time-limited grant of state, including locks, that the client must renew. |
| **Litestream** | A tool that streams SQLite WAL changes to object storage or SFTP and restores to any point in time. |
| **LTX** | Litestream 0.5's file format for replicated page sets. |
| **Mixed-version window** | The minutes of a rolling deploy in which nodes run different releases against one database. |
| **Module view cache** | Exponential Basic's rendered fragments under `var/cache/<module>/cache/` and `var/cache/<module>/user/cache/`; since 2.4.0.8 they expire after `[ModuleCache] TTL` and an edit clears them on every node through a generation stamp in the database. |
| **Node** | A server that runs the site's PHP code. |
| **Node-specific file** | A file that legitimately differs per node and that deploys never overwrite. |
| **Page cache** | Exponential Basic's whole-page cache in `var/cache/classes/site-*.php` (`SiteCache`). |
| **Patroni** | A PostgreSQL high-availability manager that promotes and demotes servers using a leader key in etcd or Consul. |
| **PgBouncer** | A PostgreSQL connection pooler. |
| **Point-in-time recovery (PITR)** | Restoring a database to its state at a chosen moment, from a base backup plus logs. |
| **Primary** | The one database server (or node) that accepts writes. |
| **PROXY protocol** | A header the load balancer prepends to a connection to tell the node the client's real address. |
| **ProxySQL** | A MySQL protocol proxy that routes connections, here to whichever server is writable. |
| **Quorum** | A majority of voters; required for safe automatic failover decisions. |
| **`read_only`** | MySQL/MariaDB setting that refuses writes from users without special privileges; the basis of fencing. |
| **Replica / standby** | A database server that follows the primary and can take over. |
| **RPO / RTO** | Recovery point objective (how much recent data may be lost) / recovery time objective (how long recovery may take). |
| **Semi-synchronous replication** | The primary waits until at least one replica has received a transaction before confirming it. |
| **Shared-memory index (`-shm`)** | SQLite's wal-index, memory-mapped by every connection on one host. |
| **Soft / hard mount** | NFS mount that returns an error after a timeout / that blocks until the server answers. |
| **Split brain** | Two servers accepting writes at once, each believing it is the primary. |
| **Sticky session** | Keeping a visitor on the same node, here by the `eZSessionCookie` value. |
| **Switchover / failover** | A planned move of the primary role without data loss / an unplanned move after the primary failed. |
| **WAL** | Write-ahead log: SQLite's `-wal` file, or PostgreSQL's transaction log used for replication. |
| **Watch check** | A health check used only for alerting, carrying no traffic decision. |

## Related

- [Clustering index](README.md)
- [FAQ](faq.md)
