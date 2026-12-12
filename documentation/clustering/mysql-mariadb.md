# MySQL and MariaDB for a clustered Exponential Basic site

**Scope.** Running Exponential Basic on one shared MySQL or MariaDB database for two or more web nodes: the driver's
behavior that shapes the design, server configuration, primary/replica replication with GTID, routing writes
through ProxySQL or HAProxy, `read_only` fencing, failover and switchover, split-brain theory, migrating from SQLite
step by step, and backup and restore.

**Driver facts** used here (no port setting, `LOCK TABLES` plus `MAX(ID)+1`, no `SET NAMES`, connection retries):
[Runtime reference, section 1.4](runtime-reference.md#14-mysql-and-mariadb-driver-ezmysqldb).

**Versions.** MariaDB 10.6, 10.11 and 11.x LTS, and MySQL 8.0 and 8.4 LTS all work with the `mysqli` driver. The
examples use MariaDB 10.11 syntax; MySQL differences are noted.

---

## 1. Design rules that follow from the driver

### 1.1 One writer

Exponential Basic allocates primary keys with `SELECT ID ... ORDER BY ID DESC LIMIT 1` plus one, under `LOCK TABLES
<table> WRITE`. A table lock is local to one server. Therefore:

- **Every write, from every node, goes to the same server.** Two writable servers (a multi-primary Galera cluster,
  two primaries in circular replication) would hand out the same ID on both and collide, or replicate conflicting
  rows.
- **Galera / MariaDB Cluster in multi-primary mode is not suitable.** Galera does not support `LOCK TABLES` in
  multi-primary setups. Galera with all traffic sent to one node (single-writer mode through a proxy) avoids the
  problem but brings Galera's own operational cost for no gain over primary/replica.
- The **primary/replica** (asynchronous or semi-synchronous) topology with exactly one writable server is the
  recommended architecture.

### 1.2 No read/write split

Exponential Basic opens one connection per request and sends every query to it. It reads what it has just written
(`MAX(ID)` after an insert, a session row after storing it), so sending reads to a lagging replica would break pages
even if the driver supported it. Replicas are **standbys and backup sources**, not read capacity. A proxy that
splits reads by query pattern (for example ProxySQL query rules routing `SELECT` to readers) must not be used for
this application.

### 1.3 Reaching the writer

Since 2.4.0.8 the driver passes `Server`, `Port` and `MySQLSocket` from `site.ini` to mysqli: `Port` (or
`Server=host:port`) chooses the TCP port, and `MySQLSocket` the Unix socket used with `Server=localhost`. Three
practical layouts:

| Layout | `site.ini` | Notes |
|---|---|---|
| Direct to a writer address | `Server=10.0.0.20` (a floating or DNS name that follows the primary), `Port=3306` | simplest; failover must move the address |
| Local proxy on each node | `Server=127.0.0.1`, `Port=6033` (the proxy's port) | node keeps working when the proxy's backend changes |
| Local server through its socket | `Server=localhost`, `MySQLSocket=/run/mysqld/mysqld.sock` | no TCP; the socket path of that server |

Sites older than 2.4.0.8 ignore `Port` and `MySQLSocket`; for them set `mysqli.default_port` or
`mysqli.default_socket` in the site's FPM pool (`php_admin_value[mysqli.default_port] = 6033`), which applies to
every mysqli connection of that pool.

Use `127.0.0.1`, not `localhost`, to reach a TCP proxy: `localhost` makes mysqli use the Unix socket.

### 1.4 Character set

The driver sends no `SET NAMES`. The connection uses the client library's default character set, and the bytes the
application stores are those of the site's locale (`kernel/classes/locale/<locale>.ini`, `LanguageISO`; for
`en_US` and `en_GB` this is `iso-8859-1`, which is also the `Content-Type` charset of the pages). Choose the
database character set accordingly:

- For a site that runs in an ISO-8859-1 locale: `CHARACTER SET latin1 COLLATE latin1_swedish_ci` (or
  `latin1_general_ci`), and set the server's `character-set-server = latin1` so a connection without `SET NAMES`
  agrees with the tables.
- For a site whose locale uses UTF-8: `utf8mb4` everywhere.

After a migration, open an article with accented characters and compare it with the source; garbled characters
(`Ã©` for `é`) mean the connection and table character sets disagree.

### 1.5 SQL mode

Exponential Basic's queries were written for MySQL's permissive defaults. Current MariaDB and MySQL enable
`STRICT_TRANS_TABLES` by default, which turns some silent conversions (an empty string into an integer column, a
too-long value) into errors. Since 2.4.0.8 the shipped schema and default content
(`update/database/content/default/data_mysql.sql`) load without an error in that mode (tested on MariaDB 10.11),
and the tests in [tests/README.md](../../tests/README.md) run against it.

Since 2.4.0.9 the kernel works with the server's strict mode left on:

- every value the kernel writes into an integer or decimal column is cast to a number first, so an empty value is
  stored as 0 (the 2.4.0.8 symptom was a 500 page for a link hit without a link ID);
- if a statement still sends an empty string for a number (code of your own, an extension), the driver runs that
  one statement again with strict mode off and logs it as a warning (`eZMySQLDB: empty string stored as 0 in a
  numeric column`); every other statement keeps the server's mode, and other bad values are still refused.

Do not relax `sql_mode` on the server for Exponential Basic 2.4.0.9 or later. On older versions, a statement that
fails with `Incorrect integer value: ''` needs either a code fix or a relaxed mode for the whole server
(`SET GLOBAL sql_mode = 'NO_ENGINE_SUBSTITUTION';`), which is acceptable only on a server dedicated to legacy
applications.

## 2. Server configuration

### 2.1 Primary

`/etc/my.cnf.d/server.cnf` on `db1` (10.0.0.21):

```ini
[mariadb]
bind-address              = 10.0.0.21
server_id                 = 21
log_bin                   = /var/lib/mysql/binlog
binlog_format             = ROW
log_slave_updates         = ON
gtid_domain_id            = 1
gtid_strict_mode          = ON
expire_logs_days          = 7          # MariaDB 10.6+: binlog_expire_logs_seconds = 604800
sync_binlog               = 1
innodb_flush_log_at_trx_commit = 1
innodb_buffer_pool_size   = 2G          # most of the RAM on a dedicated server
character-set-server      = latin1      # see 1.4
collation-server          = latin1_swedish_ci
max_connections           = 300         # >= PHP-FPM workers x nodes + admin + replication + headroom
read_only                 = OFF
```

### 2.2 Replica

On `db2` (10.0.0.22), the same with its own `server_id = 22`, and **`read_only = ON`** in the file, so the replica
starts read-only after any restart. (MySQL: also `super_read_only = ON`.)

### 2.3 Users

```sql
-- application (writes everything it needs, nothing else)
CREATE USER 'exbasic'@'10.0.0.%' IDENTIFIED BY '...';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, LOCK TABLES ON exbasic.* TO 'exbasic'@'10.0.0.%';

-- replication
CREATE USER 'repl'@'10.0.0.22' IDENTIFIED BY '...';
GRANT REPLICATION SLAVE, REPLICATION CLIENT ON *.* TO 'repl'@'10.0.0.22';
```

`LOCK TABLES` is required; without it every insert fails. `CREATE`, `ALTER`, `DROP` and `INDEX` are needed only for
upgrades; you can grant them to a separate migration user instead. The application user must **not** have `SUPER`
(or `READ_ONLY ADMIN` in MariaDB 10.11+, `CONNECTION_ADMIN` in MySQL), because those privileges bypass `read_only`
and would defeat the fence.

## 3. Replication with GTID

### 3.1 Seed the replica

```sh
# on db1: consistent copy without stopping writes (InnoDB)
mariadb-backup --backup --target-dir=/backup/seed --user=root
mariadb-backup --prepare --target-dir=/backup/seed
# copy /backup/seed to db2, then on db2 with MariaDB stopped and an empty datadir:
mariadb-backup --copy-back --target-dir=/backup/seed && chown -R mysql:mysql /var/lib/mysql
cat /backup/seed/xtrabackup_binlog_info     # file, position and GTID at the copy
```

### 3.2 Start replication

```sql
-- on db2
SET GLOBAL gtid_slave_pos = '1-21-12345';     -- the GTID from xtrabackup_binlog_info
CHANGE MASTER TO
  MASTER_HOST='10.0.0.21', MASTER_USER='repl', MASTER_PASSWORD='...',
  MASTER_USE_GTID=slave_pos, MASTER_SSL=1;
START SLAVE;
SHOW SLAVE STATUS\G      -- Slave_IO_Running: Yes, Slave_SQL_Running: Yes, Seconds_Behind_Master: 0
```

(MySQL 8: `CHANGE REPLICATION SOURCE TO SOURCE_HOST=..., SOURCE_AUTO_POSITION=1; START REPLICA;`.)

### 3.3 Why GTID

With GTID every transaction has a global identifier (`domain-server-sequence` in MariaDB, `uuid:n` in MySQL). A
replica knows exactly which transactions it has, so after a failover the remaining replicas can be pointed at the
new primary without computing binlog positions, and `gtid_strict_mode` refuses out-of-order or duplicate
transactions instead of silently diverging.

### 3.4 Semi-synchronous replication

Asynchronous replication can lose the last transactions acknowledged by the primary if it dies before the replica
received them. Semi-synchronous replication makes the primary wait until at least one replica has the transaction
in its relay log before acknowledging the commit:

```ini
# primary
rpl_semi_sync_master_enabled = ON
rpl_semi_sync_master_timeout = 1000      # ms; falls back to async when no replica answers
# replica
rpl_semi_sync_slave_enabled = ON
```

It costs one network round trip per commit, which is small on a private network. With the timeout fallback, a
replica outage degrades to asynchronous replication instead of blocking writes; monitor
`Rpl_semi_sync_master_status`.

## 4. Routing writes: ProxySQL or HAProxy

### 4.1 ProxySQL on each web node

ProxySQL listens locally on every web node and forwards to whichever server is writable. Because Exponential Basic
must not split reads (section 1.2), configure **one hostgroup** for all traffic, with ProxySQL's monitor deciding
which server belongs to it by its `read_only` flag:

```sql
-- ProxySQL admin interface (mysql -h127.0.0.1 -P6032 -uadmin -p)
INSERT INTO mysql_servers (hostgroup_id, hostname, port) VALUES (10,'10.0.0.21',3306),(10,'10.0.0.22',3306);
INSERT INTO mysql_replication_hostgroups (writer_hostgroup, reader_hostgroup, comment)
  VALUES (10, 20, 'exbasic');             -- writable servers in 10, read_only servers moved to 20
INSERT INTO mysql_users (username, password, default_hostgroup, transaction_persistent)
  VALUES ('exbasic','...',10,1);          -- everything goes to the writer hostgroup
UPDATE global_variables SET variable_value='monitor' WHERE variable_name='mysql-monitor_username';
UPDATE global_variables SET variable_value='...'     WHERE variable_name='mysql-monitor_password';
UPDATE global_variables SET variable_value='0.0.0.0:3306' WHERE variable_name='mysql-interfaces'; -- or 127.0.0.1:6033
LOAD MYSQL SERVERS TO RUNTIME; LOAD MYSQL USERS TO RUNTIME; LOAD MYSQL VARIABLES TO RUNTIME;
SAVE MYSQL SERVERS TO DISK;  SAVE MYSQL USERS TO DISK;  SAVE MYSQL VARIABLES TO DISK;
```

- Add **no** query rules that send `SELECT` to hostgroup 20.
- ProxySQL disables connection multiplexing for a client session after `LOCK TABLES` until `UNLOCK TABLES`; this is
  correct and needs no tuning.
- The monitor user needs `REPLICATION CLIENT` (to read `read_only`).
- Keep ProxySQL's users in sync with the database's users; a password change must reach every ProxySQL.
- The site uses `Server=127.0.0.1` and `Port=` the port ProxySQL listens on (6033 by default); sites older than
  2.4.0.8 need `mysqli.default_port` for the site's pool instead (section 1.3).

### 4.2 HAProxy in TCP mode

When ProxySQL is not wanted, HAProxy can route to the writable server with a check that reads `read_only`. HAProxy's
built-in `mysql-check` only proves the server answers, not that it is writable, so use an external agent: a tiny
HTTP service on each database host that returns 200 when `@@read_only = 0` and 503 otherwise (often called a
"clustercheck" script), and an HTTP check against it:

```haproxy
listen mysql_writer
    bind 127.0.0.1:3306
    mode tcp
    option httpchk GET /writable
    http-check expect status 200
    default-server inter 2s fall 3 rise 2 on-marked-down shutdown-sessions
    server db1 10.0.0.21:3306 check port 9200
    server db2 10.0.0.22:3306 check port 9200 backup
```

`on-marked-down shutdown-sessions` closes connections to a server that stopped being writable, so PHP reconnects to
the new primary instead of writing into a fenced one.

### 4.3 A moving address

The alternative to a proxy is an address that follows the primary: a floating IP (keepalived with a check script
that only holds the address while `read_only = 0`), or a DNS name with a short TTL updated by the failover tool. It
removes a component but makes clients depend on the address move being fast and on no stale ARP or DNS caches.

## 5. Fencing with read_only

**Fencing** means making sure an old primary can no longer accept writes before a new primary is promoted. In
MySQL and MariaDB the simplest fence is `read_only`:

1. Every server starts read-only (`read_only = ON` in its option file, also on the primary).
2. A small agent on the primary sets `read_only = OFF` only after it has confirmed it holds the primary role, for
   example a lock in etcd or Consul, or the failover manager's decision.
3. A server that loses the role (network partition, demotion) sets `read_only = ON` itself, and the failover
   manager sets it again from outside when it can reach the server.
4. The application user has no privilege that bypasses `read_only`.

With proxies that follow `read_only` (section 4.1) and an HAProxy check that follows it (4.2), the fence also moves
the traffic. A fenced server returns `ERROR 1290 (HY000): The MariaDB server is running with the --read-only
option` to any write; Exponential Basic shows an error page for that request, which is the intended outcome during a
failover.

## 6. Failover and switchover

### 6.1 Switchover (planned)

Moves the primary role with no data loss, for maintenance or upgrades:

1. Check the replica is current: `Seconds_Behind_Master = 0`, `Gtid_IO_Pos` equal to the primary's
   `gtid_binlog_pos`.
2. On the primary: `SET GLOBAL read_only = ON;` (writes now fail; pages that only read keep working).
3. Wait until the replica has applied everything: `SELECT MASTER_GTID_WAIT('<primary gtid_binlog_pos>', 30);`
   returns 0.
4. On the replica: `STOP SLAVE; RESET SLAVE ALL; SET GLOBAL read_only = OFF;` It is the new primary.
5. On the old primary: `CHANGE MASTER TO MASTER_HOST='10.0.0.22', ..., MASTER_USE_GTID=current_pos; START SLAVE;`
6. Proxies move traffic within one monitor interval; check `SELECT @@hostname` through the proxy from a web node.
7. Write test: edit something in the admin, check it on the new replica.

The write pause is the time between steps 2 and 6, usually seconds. Tools such as replication-manager (GPL) or
Orchestrator-style managers automate these steps; MaxScale's failover features are under a source-available
license. Choose by license and test the tool's switchover before trusting its failover.

### 6.2 Failover (unplanned)

The primary is gone:

1. **Confirm it is gone**, not just unreachable from where you stand: check from the web nodes and from the replica.
   If it is merely partitioned, fence it first (power off through the provider's API, firewall it, or make sure its
   agent set `read_only = ON`).
2. Pick the most advanced replica (highest GTID position).
3. Promote it: `STOP SLAVE; RESET SLAVE ALL; SET GLOBAL read_only = OFF;`
4. Proxies follow `read_only`; a moving address is moved now.
5. Point remaining replicas at it with `MASTER_USE_GTID=slave_pos`.
6. When the old primary returns, it must **not** rejoin as a primary: it comes up read-only (option file) and is
   rebuilt as a replica. If it had transactions that never reached the new primary (asynchronous replication),
   `gtid_strict_mode` will refuse to replicate; save those transactions (`mariadb-binlog` of the old primary's last
   binlog from its last replicated GTID) for manual review, then reseed it.

What the application sees: requests in flight during the switch fail or wait up to the driver's 20-second connect
retry; sessions and carts are in the database and survive; anything committed on the old primary but not
replicated is lost unless recovered in step 6.

### 6.3 Automatic failover

Automatic promotion is worth it only with reliable fencing and a quorum: three voting members (two database nodes
plus a witness, or an etcd/Consul cluster) so a partitioned primary cannot be promoted around. Without a quorum,
prefer manual failover with a tested runbook; a site down for ten minutes is better than two primaries.

## 7. Split brain

**Split brain** is two servers accepting writes at the same time, each believing it is the primary. For Exponential
Basic it is especially damaging: both hand out the same IDs (`MAX(ID)+1`), so the two histories cannot be merged by
replaying one onto the other.

How it happens: a network partition between the primary and the failover manager, a manual promotion while the old
primary still serves some web nodes, a restarted old primary that comes up writable, two failover tools acting at
once.

How it is prevented:

- **Fencing before promotion** (section 5); "stonith" (power off the old primary) where fencing cannot be confirmed.
- **Quorum**: a decision needs a majority of an odd number of voters.
- **Read-only by default** in every option file.
- **One writer address or one proxy decision**, never per-node choices that can disagree.

How it is repaired: stop writes on one side, take a consistent dump of both, decide which side is authoritative,
and replay the other side's changes by hand, table by table, with new IDs. Prevention is far cheaper.

## 8. Migrating from SQLite

### 8.1 Plan

- Downtime: from "stop writes" to "site points at MySQL", typically minutes for a database of a few hundred MB.
- Rehearse the whole procedure on a copy first and time it.
- Session rows need not be migrated (visitors sign in again); this keeps the export small.

### 8.2 Steps

1. **Generate the schema** of the release you run:
   ```sh
   cd /var/www/example.com
   ./bin/shell/db-generate.sh --skip-disclaimer --mysql
   ls -l update/generated/publish_mysql.sql
   ```
2. **Create the database** (character set per section 1.4) and load the schema:
   ```sh
   mariadb -e "CREATE DATABASE exbasic CHARACTER SET latin1 COLLATE latin1_swedish_ci;"
   mariadb exbasic < update/generated/publish_mysql.sql
   ```
3. **Compare table lists**: tables in SQLite that are not in the generated schema (added by an older upgrade or an
   extension) need their own `CREATE TABLE` first.
   ```sh
   sqlite3 var/site/db/site.db "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '\_litestream%' ESCAPE '\';" | sort > var/tmp/sqlite-tables.txt
   mariadb -N exbasic -e "SHOW TABLES;" | sort > var/tmp/mysql-tables.txt
   comm -3 var/tmp/sqlite-tables.txt var/tmp/mysql-tables.txt
   ```
   MySQL table names are case-sensitive on Linux; the generated schema uses the same mixed-case names as SQLite
   (`eZArticle_Article`).
4. **Stop writes** on the site, then take a consistent copy:
   `sqlite3 var/site/db/site.db ".backup 'var/tmp/migrate.db'"`.
5. **Export data as INSERT statements**, table by table, with explicit column lists so column order differences do
   not matter:
   ```sh
   #!/usr/bin/env bash
   # export-sqlite-to-mysql.sh <sqlite.db> <out.sql>
   set -euo pipefail
   DB=$1; OUT=$2; : > "$OUT"
   # SQLite writes backslashes literally; MySQL would read them as escapes unless told not to.
   echo "SET SESSION sql_mode=CONCAT(@@sql_mode,',NO_BACKSLASH_ESCAPES');" >> "$OUT"
   echo "SET FOREIGN_KEY_CHECKS=0; SET UNIQUE_CHECKS=0; SET autocommit=0;" >> "$OUT"
   for t in $(sqlite3 "$DB" "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name;"); do
     case "$t" in eZSession_Session|eZSession_SessionVariable|_litestream_*) continue ;; esac
     cols=$(sqlite3 "$DB" "SELECT group_concat(name, ',') FROM pragma_table_info('$t');")
     sqlite3 "$DB" ".mode insert $t" "SELECT $cols FROM \"$t\";" \
       | sed "s/^INSERT INTO \"\?$t\"\? VALUES/INSERT INTO $t ($cols) VALUES/" >> "$OUT"
     echo "COMMIT;" >> "$OUT"
   done
   ```
   SQLite's `.mode insert` writes standard SQL literals (`'O''Brien'`, `NULL`, numbers, `X'..'` for blobs) and
   writes a value containing line breaks as `replace('...\n...','\n',char(10))`. MySQL and MariaDB accept all of
   these once `NO_BACKSLASH_ESCAPES` is set for the session, which the script's first line does; without it, every
   backslash in article text would be read as an escape. Tables named `_litestream_*` were created by Litestream
   versions before 0.5 for their own bookkeeping and are skipped. On a 125 MB demo database the export takes about
   7 seconds and produces about 150 MB of SQL. Load it with the connection character set equal to the database's:
   ```sh
   mariadb --default-character-set=latin1 exbasic < var/tmp/export.sql
   ```
6. **Verify row counts** per table, both sides:
   ```sh
   for t in $(cat var/tmp/sqlite-tables.txt); do
     a=$(sqlite3 var/tmp/migrate.db "SELECT COUNT(*) FROM \"$t\";")
     b=$(mariadb -N exbasic -e "SELECT COUNT(*) FROM \`$t\`;")
     [ "$a" = "$b" ] || echo "DIFF $t sqlite=$a mysql=$b"
   done
   ```
   Only the session tables should differ.
7. **Switch the settings** in `settings/override/site.ini.append`:
   ```ini
   [site]
   DatabaseImplementation=mysql
   Server=127.0.0.1
   Database=exbasic
   User=exbasic
   Password=...
   ```
8. **Clear caches** (`var/cache/` contents, the module view caches under `var/cache/<module>/cache/`) and reload PHP-FPM.
9. **Test**: front page, an article with non-ASCII characters, an image, a product, sign-in, a cart, an admin edit,
   a new registration (exercises `LOCK TABLES` and `nextID()`).
10. **Resume traffic.** Keep `migrate.db` and the original SQLite file until the first MySQL backup has been
    restored successfully.

Rollback: switch the settings back to SQLite; changes made after the switch are then only in MySQL.

## 9. Backup and restore

### 9.1 Logical backups

```sh
mariadb-dump --single-transaction --routines --triggers --events --hex-blob \
  --default-character-set=latin1 exbasic | zstd -q > /backup/exbasic-$(date +%F).sql.zst
```

`--single-transaction` gives a consistent snapshot of InnoDB tables without locking writers. Run dumps against the
**replica** to keep load off the primary; add `--dump-slave=2` (MariaDB) to record the primary's position in the
dump as a comment.

### 9.2 Physical backups

`mariadb-backup` (MariaDB) or Percona XtraBackup / MySQL Enterprise Backup (MySQL) copy the data files hot and are
much faster to restore for large databases. Prepare the backup right after taking it, so you know it is usable.

### 9.3 Point-in-time recovery

Keep binary logs (`expire_logs_days` covering at least the interval between full backups, copied off the server).
To restore to just before an accident at 10:42:

```sh
# 1. restore the last full backup into a new server or database
# 2. replay binlogs from the backup's position up to 10:41:59
mariadb-binlog --start-position=<pos from backup> --stop-datetime="2026-12-01 10:41:59" \
  /backup/binlogs/binlog.0000{41,42} | mariadb exbasic_restore
```

### 9.4 Restore drill

Every quarter: restore the newest backup into a throwaway database, point a staging copy of the site at it, sign in
and open a few pages. Record the time it took; that is your real recovery time.

## 10. Checklist

- [ ] Exactly one writable server; every option file says `read_only = ON` and the agent or tool lifts it on the
      primary only.
- [ ] GTID with `gtid_strict_mode`; semi-synchronous replication if losing the last seconds is unacceptable.
- [ ] Proxy or address follows `read_only`; no read/write split.
- [ ] Application user has `LOCK TABLES` and nothing that bypasses `read_only`.
- [ ] Character set of server, database and connection matches the site's locale.
- [ ] Switchover rehearsed and timed; failover runbook written with the fencing step first.
- [ ] Daily dumps from the replica, binlogs kept off-server, quarterly restore drill.

## Related

- [Overview and decision guide](overview.md)
- [Runtime reference](runtime-reference.md)
- [PostgreSQL](postgresql.md)
- [Operations and disaster recovery](operations.md)
- [Clustering index](README.md)
