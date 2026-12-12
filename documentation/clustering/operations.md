# Operating a clustered Exponential Basic site

**Scope.** Day-to-day operation of a cluster: monitoring and health endpoints, logs, scheduled jobs, backups and
restore drills, capacity planning and load targets, and security (network isolation, TLS between nodes, secrets).
Disaster recovery runbooks are in [Disaster recovery](disaster-recovery.md).

---

## 1. Monitoring

### 1.1 What to watch

| Layer | Signal | Warning | Critical |
|---|---|---|---|
| Site, from outside | front page through the load balancer: status, time, title text | > 2 s | not 200 or title missing, 2 checks in a row |
| Load balancer | servers UP per backend; backend running on backup or floor | backup in use | no server UP |
| Each node | health endpoint ([Load balancers](load-balancers.md#2-what-a-health-check-must-prove)) and `exp-health.php` | slow | failing |
| PHP-FPM | active vs. max children, listen queue, slow log | active > 80 % of max | queue > 0 for minutes |
| Node | load per core, memory, swap, disk space and inodes (`var/` grows) | load/core > 1, disk > 80 % | disk > 90 %, swapping |
| SQLite | size of `-wal`, `database is locked` in logs, Litestream lag and errors, nightly verify | WAL growing for hours | verify failed |
| MySQL/MariaDB | replication running, lag, `read_only` on the replica, connections vs. max | lag > 10 s | replication stopped, two writable servers |
| PostgreSQL | Patroni leader, replication lag, etcd health | lag | no leader |
| NFS | mount present (marker file), latency of a `stat`, server reachable | slow | marker missing |
| Certificates | days to expiry at the load balancer and at every node that terminates TLS | < 30 days | < 7 days |
| Backups | age of the newest backup and of the newest successful restore test | > 26 h | > 50 h |

The single most important alert: **"two writable databases"** (MySQL: two servers with `read_only=0`; PostgreSQL:
two primaries). It means split brain is in progress.

### 1.2 Health endpoints summary

| Endpoint | Answered by | Use |
|---|---|---|
| `/exp-cluster-health.txt` (static) | the node's web server | load balancer traffic check |
| `/exp-health.php` | PHP + database | monitoring, watch-only backend |
| PHP-FPM `pm.status_path` (for example `/fpm-status`, restricted) | PHP-FPM | worker saturation |
| HAProxy stats socket / page | HAProxy | backend and server states |

### 1.3 External synthetic checks

Monitor from at least two locations outside your network, through the public name, for the front page, one
article, the admin login page (status only) and the TLS certificate. Internal checks cannot see DNS, routing or
certificate problems.

## 2. Logs

- Application errors: `var/log/error.log` and `var/log/<LogFileName>_<date>.log` (`site.ini [site] LogDir`,
  `LogFileName`) on each node.
- Web server access and error logs on each node; the load balancer's log (HAProxy `option httplog`) is the single
  place that sees every request and which server handled it.
- Ship logs to a central host (rsyslog, journald forwarding, Vector, Fluent Bit) and keep them local as well for a
  few days. Never write logs to NFS.
- Add the node name to every shipped line. When a page fails, the load balancer log says which node served it; the
  node's logs say why.
- Rotate `var/log/` with logrotate (`copytruncate` or a reload, daily, keep 14) on every node. The application
  creates a new dated file per day for `error_reports_*`, so those need age-based removal
  (`find var/log -name 'error_reports_*.log' -mtime +30 -delete` from a timer, after shipping).

## 3. Time

All nodes, database servers and the load balancer synchronize time (chrony). Session expiry and page cache timeouts
use each node's clock; database timestamps (`LastAccessed`, statistics) use the PHP node's clock, so a node with a
skewed clock ages sessions differently. Alert on an offset above one second.

## 4. Scheduled jobs in a cluster

| Job | Run on | How often |
|---|---|---|
| `kernel/ezsession/admin/cron.php` (session cleanup) | one node (shared DB) or every node (per-node SQLite, each its own DB) | daily |
| `kernel/ezstats/admin/cron.php` (statistics) | as above | hourly or daily, per reporting needs |
| `kernel/ezbulkmail/user/cron.php` (bulk mail queue) | **exactly one node** | every few minutes |
| `kernel/eznewsfeed/admin/cron.php` (feed import) | exactly one node | hourly |
| `kernel/ezarticle/admin/cron.php`, `ezfilemanager`, `eztrade`, `ezbug` | exactly one node | per module docs |
| Export feeds (`bin/cron/export_*.cron`) | one node | daily |
| Litestream verify, SQLite `.backup` | each node with a SQLite database | nightly |
| Cache sweeps (module caches older than N minutes, if used) | every node | every few minutes |

Rules:

- **A job that sends mail, imports, or changes shared data runs on one node only.** Two nodes running the bulk mail
  queue at once send every mail twice.
- **Run it on the node that serves the site.** With per-node SQLite the job must run where the live database is (the
  primary). If the load balancer fails over, the job must follow, or it works on the wrong database. A guard at the
  start of the job that asks the load balancer which node is active (or checks a role file maintained by your
  failover procedure) prevents this.
- Run jobs from the site root as the site user, at low priority, with a lock so a slow run does not overlap the
  next:
  ```ini
  # /etc/systemd/system/exbasic-sessions.service
  [Service]
  Type=oneshot
  User=exbasic
  WorkingDirectory=/var/www/example.com/current
  ExecStart=/usr/bin/flock -n /run/lock/exbasic-sessions.lock /usr/bin/php kernel/ezsession/admin/cron.php
  Nice=10
  IOSchedulingClass=idle

  # /etc/systemd/system/exbasic-sessions.timer
  [Timer]
  OnCalendar=*-*-* 04:15:00
  RandomizedDelaySec=15min
  Persistent=true
  [Install]
  WantedBy=timers.target
  ```
- systemd timers log every run in the journal and can be checked with `systemctl list-timers`; prefer them to cron.

## 5. Backups

### 5.1 What to back up

| Data | Method | Frequency | Retention (example) |
|---|---|---|---|
| SQLite database | Litestream (continuous) + `.backup` file | continuous + daily | Litestream defaults; dailies 14, weeklies 8, monthlies 12 |
| MySQL/MariaDB | dump or physical backup from the replica + binlogs | daily + continuous binlogs | the same |
| PostgreSQL | pgBackRest full/diff + WAL archive | weekly full, daily diff, continuous WAL | the same |
| `var/site/storage` | snapshots on the NFS server + off-site copy | hourly snapshots, daily copy | 72 hours of snapshots, dailies 30 |
| `settings/override/` and node-specific files | encrypted copy (contains secrets) | on change | all versions |
| Code | the git repository and release artifacts | on release | all |
| Load balancer, web server, PHP, NFS and database configuration | configuration management repository or copies | on change | all |

Keep at least one copy **off-site and offline from the production credentials** (a backup host the production
servers can write to but not delete from, or object storage with object lock). Ransomware and operator mistakes
delete online backups along with production.

### 5.2 The 3-2-1 rule

Three copies, on two kinds of storage, one off-site. Replication (Litestream, MySQL replicas, NFS replicas) counts as
availability, not as one of the three copies, unless it keeps history (Litestream's point-in-time retention does,
within its window).

## 6. Restore drills

A backup is proven only by a restore. Every quarter, and after any change to the backup setup:

1. Restore the database (SQLite from Litestream or a `.backup` file; MySQL from a dump plus binlogs; PostgreSQL
   from pgBackRest) into a throwaway location.
2. Restore a sample of `var/site/storage` (or all of it, if time allows).
3. Start a staging copy of the site on it (a separate host name, not in the load balancer, not indexed).
4. Check: front page, an article, an image, sign-in with a test account, an order in the admin.
5. Record: date, backup age, restore duration, problems. The duration is your real recovery time.
6. Remove the throwaway copy and the test account.

## 7. Capacity planning and load targets

### 7.1 Measure first

- Requests per second at peak, split into anonymous (cacheable) and with session.
- PHP time per uncached page (PHP-FPM slow log, `request_terminate_timeout`, or `%{time}` in access logs).
- Database time per request (`SQLOutput` and debug output on a staging copy, or the database's slow log).

### 7.2 Sizing PHP-FPM

```
pm.max_children  ~=  (RAM for PHP) / (average worker RSS)
peak uncached rps per node  ~=  pm.max_children / (average PHP time per page in seconds)
```

A worker of Exponential Basic typically uses 30 to 60 MB. With 4 GB for PHP and 50 MB workers, about 80 children;
with 150 ms per uncached page, about 500 uncached pages per second at full saturation, assuming enough CPU cores.
In practice CPU is the limit first: plan for one busy worker per core for CPU-bound rendering, more when requests
wait on the database or disk.

### 7.3 Targets

- Each node, alone, must carry the full peak (active/passive, or active/active surviving one node loss). Plan for
  the peak at no more than 60 to 70 % of one node's capacity.
- Load average per core below 1 at peak on serving nodes; batch jobs at idle priority so they never compete.
- Database: connections in use below 70 % of `max_connections`; replication lag near zero at peak.
- A front cache serving anonymous pages often removes 80 % or more of PHP work; it is usually the cheapest capacity
  you can add.

### 7.4 Database-specific limits

- **SQLite:** one writer at a time. Writes per page view (statistics, sessions) are the limit, not reads. With
  statistics disabled and sessions only for visitors who sign in or shop, a single SQLite file carries a busy site.
- **MySQL/MariaDB and PostgreSQL:** connections (`PHP workers x nodes`, or pool size behind PgBouncer), buffer pool
  sized to the working set, and the `LOCK TABLES` serialization on hot tables during bursts of inserts.

## 8. Security

### 8.1 Network isolation

- Only the load balancer is reachable from the internet, on ports 80 and 443. Nodes accept HTTP only from the load
  balancer's address; SSH only from an administrative network or bastion.
- Database ports (3306, 5432, 6432, ProxySQL's 6032 admin port), NFS (2049), etcd (2379, 2380), Patroni (8008),
  HAProxy's stats and socket, and Litestream's targets are reachable only on the private network, from the hosts
  that need them. Write the firewall rules per port and source.
- Use a private network from the provider, or an encrypted mesh (WireGuard) when nodes are in different networks
  or data centers.

### 8.2 TLS between nodes

- Public TLS terminates at the load balancer. Between the load balancer and the nodes, use either a private network
  or the mesh (traffic already encrypted), or re-encrypt to the nodes (`server web1 10.0.0.11:443 ssl verify
  required ca-file /etc/haproxy/internal-ca.pem`).
- Database replication and client connections across untrusted networks use TLS (`MASTER_SSL=1`, `sslmode=verify-
  full`), or run over the mesh.
- Patroni REST API and etcd use TLS with client certificates when they cross any network you do not fully control.

### 8.3 Secrets

- Database passwords and keys live in `settings/override/site.ini.append` (mode 0640, owned by root and readable by
  the site group), never in `settings/site.ini` and never in a public repository.
- Litestream, backup and object storage credentials in root-only environment files (0600) referenced by the
  service, not in YAML or the command line.
- Separate database users: the application user (no DDL privileges if migrations run separately, no privileges
  that bypass `read_only`), a migration user, a replication user, a monitor user, a backup user.
- Rotate credentials when a person with access leaves; rotation means: create the new secret, deploy it to all nodes
  in one rolling deploy, then remove the old one.

### 8.4 Application-level

- Protect the admin host with an additional layer (HTTP authentication, client certificates, or an address
  allowlist at the load balancer).
- Keep `.htaccess` (or the nginx equivalent) rules that deny direct access to `settings/`, `var/site/db/`,
  `var/log/`, `bin/`, `update/`, `vendor/`, `.git/` and `composer.*`. A SQLite file downloadable over HTTP is a
  complete data breach.
- A request filter loaded from `config.php` (for example a request shield that rate-limits crawlers and asks
  suspicious clients for a browser check) runs before Exponential Basic on every node; deploy its rules with the
  code and make sure it sees real client addresses.

## Related

- [Disaster recovery](disaster-recovery.md)
- [Load balancers](load-balancers.md)
- [SQLite](sqlite.md) / [MySQL and MariaDB](mysql-mariadb.md) / [PostgreSQL](postgresql.md)
- [Clustering index](README.md)
