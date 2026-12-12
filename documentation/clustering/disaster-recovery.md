# Disaster recovery runbooks

**Scope.** Step-by-step runbooks for the failures a clustered Exponential Basic site will meet over its lifetime:
a web node lost, the database primary lost (SQLite, MySQL/MariaDB, PostgreSQL), the NFS server lost, the load
balancer lost, split brain, data deleted by mistake, and the whole site lost. Each runbook says how to recognize the
failure, what to do first, how to recover, and how to verify.

**Before you need them:** write your site's actual host names, addresses and commands into a copy of these
runbooks, store it where you can read it when the site is down (not only on the site's servers), and rehearse each
one at least once a year.

---

## 0. General rules during an incident

1. **Stabilize before you repair.** Get visitors a working site (failover, maintenance page, front cache serving
   stale pages) before you investigate.
2. **One person decides, everyone else assists.** Two operators running failovers at once is how split brain
   happens.
3. **Never destroy evidence or data during the incident.** Rename instead of delete; keep the old primary's data
   directory, the corrupt SQLite file, the logs.
4. **Write down every action with its time** (a shared text file is enough). The post-incident review needs it.
5. **Fence before you promote.** A database server you think is dead may still accept writes from somewhere.

## 1. A web node is lost

**Recognize:** the load balancer shows the node DOWN; monitoring of that node fails; the other node takes traffic
(backup in use, or the floor).

**Immediate:**
1. Confirm the other node serves: front page through the load balancer, the admin login page.
2. Put the lost node in `maint` on the load balancer so it does not flap back in half-broken.
3. Check the scheduled jobs: if the lost node ran the single-node jobs (bulk mail, feed import, session cleanup on
   per-node SQLite), start them on the surviving node.

**With per-node SQLite:** the surviving node serves its own copy of the data. Sessions and carts of the lost node are
gone; orders taken on the lost node are in its database (and in its Litestream replica). If the lost node is not
coming back soon, restore its database from Litestream to a safe place to recover those orders by hand later.

**Recover:**
1. Repair or rebuild the node (same OS, PHP and extensions: [Single node to two nodes, step 1](single-to-two-nodes.md#step-1-prepare-the-second-node-identically)).
2. Deploy the current release to it from the build source; restore node-specific files from the encrypted settings
   backup.
3. Per-node SQLite: seed its database from the serving node with `.backup` (or restore its own from Litestream if it
   is to keep its history), then start Litestream for it.
4. Mount the shared storage and check the marker file.
5. Probe it directly, then set it `ready` on the load balancer.

**Verify:** both nodes UP; drift check equal; a failover test in the next quiet hour.

## 2. SQLite: the primary node's database is lost or corrupt

**Recognize:** `database disk image is malformed` in `var/log/`, pages failing on some content, `PRAGMA
quick_check` not `ok`, or the file missing (Exponential Basic would then start an empty one: the site shows no
content, the admin login fails).

**Immediate:**
1. Fail over to the backup node if it is healthy (drain the primary), or put the site in maintenance.
2. Stop writes on the primary (stop its PHP-FPM pool for the site) and stop Litestream on it.
3. Move the damaged `site.db`, `site.db-wal`, `site.db-shm` aside (rename; keep them).

**Recover:**
1. Restore the newest good state:
   ```sh
   litestream restore -config /etc/litestream.yml -o var/tmp/site-restored.db /var/www/example.com/var/site/db/site.db
   sqlite3 var/tmp/site-restored.db "PRAGMA integrity_check;"
   ```
   If the corruption was replicated (it happened in the application, not on disk), restore to a time before it
   with `-timestamp`.
2. Put it in place as described in [SQLite, section 4.5](sqlite.md#45-restore), owned by the site user.
3. Start Litestream, then PHP-FPM. Check the site directly on the node, then return it to the load balancer.

**Verify:** `integrity_check` ok, Litestream log shows replication, the nightly verify passes the next morning.

**Find the cause:** disk errors (`dmesg`, SMART, ZFS `zpool status`), a file copied over the live database, the
database on a network mount, a process killed while writing on a file system without proper `fsync`.

## 3. MySQL/MariaDB: the primary is lost

**Recognize:** pages show `Couldn't connect to database` or a PHP error; the proxy has no writable server; the
replica's `SHOW SLAVE STATUS` shows the IO thread connecting.

**Immediate:**
1. **Fence the old primary.** Make sure it cannot accept writes if it is merely unreachable: power it off through
   the provider, block 3306 on it, or confirm its agent set `read_only = ON`.
2. Decide: wait for it (minutes, if it is rebooting) or fail over.

**Fail over:**
1. Pick the most advanced replica (highest `gtid_slave_pos`/`Gtid_IO_Pos`).
2. On it: `STOP SLAVE; RESET SLAVE ALL; SET GLOBAL read_only = OFF;` (and persist `read_only = OFF` only on the new
   primary's option file after the incident).
3. Check the proxies (ProxySQL `SELECT * FROM runtime_mysql_servers;`) or the moving address point at it.
4. Check the site: sign in, make a test edit, view it from both web nodes.

**Afterwards:** rebuild the old primary as a replica of the new one. If it has transactions that were never
replicated, extract them from its binlog before reseeding, and decide with the site owner what to replay. Details:
[MySQL and MariaDB, section 6](mysql-mariadb.md#6-failover-and-switchover).

## 4. PostgreSQL: the primary is lost

**Recognize:** `patronictl list` shows no leader or a new one; HAProxy's writer backend changes server.

**With Patroni:** failover is automatic within about `ttl` seconds. Verify `patronictl list` shows one leader,
replication to the remaining standby, and the site writes. When the old primary returns, Patroni rewinds it to a
standby; check `patronictl list` again.

**Without a working Patroni or etcd:** do not promote by hand unless you can fence the old primary; `pg_ctl
promote` on a standby while the old primary still accepts writes is split brain.

## 5. NFS server lost

**Recognize:** images and downloads fail (soft mounts) or PHP-FPM workers hang in `D` state (hard mounts); the
marker file check fails on every node.

**Immediate:**
1. With hard mounts and hanging workers: fail the site over to a front cache serving stale pages if you have one;
   otherwise lazy-unmount on the nodes (`umount -f -l /mnt/example-storage`) to free PHP-FPM, accepting broken
   images, and restart PHP-FPM.
2. Stop uploads: put the admin in maintenance, so nothing is written under an unmounted path.

**Recover:**
1. Bring the NFS server back, or promote its replica: restore the newest snapshot or off-site copy to a new export,
   then point every node's mount at it (fstab, `systemctl daemon-reload`, `umount -l`, access the automount).
2. Check the marker file and a recent upload on every node.
3. Look for files written to local disk under the mount point while it was missing, and move them onto the share.

**Verify:** byte-identical sample files from every node; snapshots and the off-site copy running again.

## 6. Load balancer lost

**Recognize:** the site is unreachable from outside while every node answers directly
(`curl --resolve www.example.com:443:<node>`).

**Immediate (single load balancer):**
1. If it can be restarted quickly, do so; check its configuration with `haproxy -c` before reloading anything.
2. Otherwise point DNS at the primary node's public address (if nodes have one and terminate TLS), or start the
   standby load balancer from configuration management, and move the public address or DNS to it.

**Long term:** two load balancers with a floating address (VRRP) or DNS failover, rehearsed.

## 7. Split brain

**Recognize:** two database servers accept writes (monitoring alert); records with the same ID differ between
servers; users report data that appears and disappears depending on the node.

**Immediate:**
1. **Stop writes everywhere**: maintenance mode on the load balancer for the whole site, or `read_only = ON` on both
   MySQL servers.
2. Note the time window: when did the second writer start accepting writes?

**Recover:**
1. Choose the authoritative side (usually the one that took most writes, or the one the load balancer sent most
   traffic to).
2. Take consistent dumps of both sides.
3. For the window, extract the other side's changes (binlog for MySQL, logical decoding or table diffs for
   PostgreSQL, per-table comparison by timestamp columns for SQLite).
4. Replay them on the authoritative side by hand, with new IDs where they collide (orders, users, articles).
   Exponential Basic's `MAX(ID)+1` IDs collide in every table that took inserts on both sides.
5. Rebuild the other side as a replica of the authoritative one. Resume writes.
6. Find out how fencing failed and fix it before the next failover.

## 8. Data deleted or damaged by a person or a bad import

**Recognize:** content missing or wrong, but the database is healthy.

**Recover without stopping the site:**
1. Find the time just before the mistake (admin logs, access logs, the editor).
2. Restore a copy of the database to that time in a separate place: Litestream `-timestamp`, MySQL full backup
   plus binlog replay with `--stop-datetime`, or PostgreSQL point-in-time recovery.
3. Copy the missing rows from the restored copy into the live database (export the affected rows as `INSERT`
   statements; check IDs are still free). Restore matching files from storage snapshots.
4. Clear the module caches and the page cache on every node.

## 9. The whole site lost (all nodes, data center)

1. Provision new hosts (or a single node: a site that runs on one node in an emergency is better than none).
2. Deploy the newest release from the code repository.
3. Restore settings and secrets from the encrypted backup.
4. Restore the database: SQLite from Litestream (only the configuration and the object storage or SFTP credentials
   are needed), MySQL/PostgreSQL from the newest full backup plus logs.
5. Restore `var/site/storage` from the off-site copy.
6. Point DNS at the new load balancer or node.
7. Verify like a restore drill. Then rebuild redundancy.

The time this takes, measured in the restore drills, is the site's real recovery time objective; the age of the
newest restorable data is its recovery point objective. Write both down and agree them with the site owner.

## 10. After every incident

- A short written review: what happened, when, impact, what worked, what did not, actions.
- Update these runbooks with what you learned.
- Add a monitoring check that would have caught it earlier.

## Related

- [Operations](operations.md)
- [Troubleshooting](troubleshooting.md)
- [Clustering index](README.md)
