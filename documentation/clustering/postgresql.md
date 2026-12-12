# PostgreSQL for a clustered Exponential Basic site

**Scope.** What Exponential Basic 2.4 provides for PostgreSQL, what changed in 2.4.0.8 to make a site run on a
PostgreSQL server with its default settings, and how to run it clustered: streaming replication, Patroni with etcd,
connection pooling with PgBouncer, routing to the primary, failover and switchover, and migration from SQLite or
MySQL.

**Driver facts:** [Runtime reference, section 1.5](runtime-reference.md#15-postgresql-driver-ezpostgresqldb).

---

## 1. Where PostgreSQL support stands

| Part | State in 2.4.0.8 |
|---|---|
| Driver `eZPostgreSQLDB` (`pgsql` extension, `pg_pconnect`) | ships, selected with `DatabaseImplementation=postgresql`; works with the server defaults (`standard_conforming_strings = on`) |
| Schema | ships per module in `kernel/<module>/sql/postgresql/`, generated from the MySQL schema; `bin/shell/db-generate.sh --postgresql` builds `update/generated/publish_postgresql.sql` |
| Default content data | ships as `update/database/content/default/data_postgresql.sql` |
| Testing | `vendor/bin/phpunit` runs on SQLite, MariaDB 10.11 and PostgreSQL 19 ([tests/README.md](../../tests/README.md)); on PostgreSQL 19 with the default content about 400 user-site pages and 400 admin pages were crawled without a database error |

Both MySQL/MariaDB and PostgreSQL are shared databases a cluster can use. Choose by what the team already operates;
the [MySQL and MariaDB](mysql-mariadb.md) page covers the other option.

## 2. PostgreSQL fixes in 2.4.0.8

Sites on 2.4.0.7 or older need these fixes before PostgreSQL can carry production traffic; upgrade to 2.4.0.8 or
later rather than patching. What changed:

### 2.1 String escaping

`escapeString()` uses `pg_escape_string()` on the connection: a quote becomes `''` and a backslash stays a
backslash, which is what PostgreSQL reads with its default `standard_conforming_strings = on` (since 9.1). Leave
that setting at `on`.

*Before 2.4.0.8* the driver wrote `\'`, so any value with an apostrophe broke the statement; the only workaround was
`ALTER DATABASE ... SET standard_conforming_strings = off`.

### 2.2 `LIMIT` and `OFFSET`

Every driver has `limitSQL( $limit, $offset )`, which returns `LIMIT <count> OFFSET <offset>`, accepted by
PostgreSQL, MySQL, MariaDB and SQLite alike. The drivers' `Limit`/`Offset` parameters use it, and so do the nine
module queries that used to build MySQL-only `LIMIT <offset>, <count>` (articles, article forms, products, product
forms, voucher e-mails and mails, bugs, bug modules, quiz scores). A test fails if a module builds the old form
again. Code of your own that pages a query should use it too:

```php
$db->array_query( $rows, "SELECT ID FROM eZArticle_Article ORDER BY ID" . $db->limitSQL( $limit, $offset ) );
```

### 2.3 Empty strings where a number is expected

The kernel was written for MySQL, which reads `WHERE ID=''` as `WHERE ID=0`. PostgreSQL refuses such a statement
(`invalid input syntax for type integer: ""`). When it does, the driver replaces that one `''`, at the position
PostgreSQL reports, with `'0'` and runs the statement again; text columns compared with `''` are left alone. Inside
a transaction a statement containing `''` runs under a savepoint, so the refusal does not abort the transaction.

### 2.4 Grouping

PostgreSQL requires every selected column to be grouped, aggregated or functionally dependent on the grouped primary
key, and a `SELECT DISTINCT` to select the columns it is ordered by. Four queries did not (articles by author,
products in a category, bugs in a module, forums in a category); they do since 2.4.0.8.

### 2.5 Error visibility

`query()` keeps the last error in `$db->Error` and prints it only with `DebugOutput=enabled`. When testing a site of
your own on PostgreSQL, enable `DebugOutput` on a staging copy, or set `log_min_error_statement = error` on the
server and watch its log.

### 2.6 Connection string

The connection string is `host=<Server> dbname='<Database>' user='<User>' password='<Password>'`. Since 2.4.0.8
the database name, user and password are quoted, so they may contain spaces or quotes. `Server` is passed as it is,
which is how a port or TLS mode is set:

```ini
[site]
DatabaseImplementation=postgresql
Server=127.0.0.1 port=6432 sslmode=disable
Database=exbasic
User=exbasic
Password=...
```

`Port` in `site.ini` is read by the MySQL driver only. A persistent connection that an earlier request left inside a
transaction is rolled back before it is used.

### 2.7 Schema and default content

The PostgreSQL schema files are generated from the MySQL ones with `bin/shell/php/mysqltopostgresql.php`, and so is
the default content. A new site:

```sh
./bin/shell/db-generate.sh --skip-disclaimer --postgresql
createdb -E UTF8 -T template0 exbasic
psql -v ON_ERROR_STOP=1 exbasic -f update/generated/publish_postgresql.sql
psql -v ON_ERROR_STOP=1 exbasic -f update/database/content/default/data_postgresql.sql
```

Both files load into PostgreSQL 19 without an error (297 tables). After changing a module's MySQL schema,
regenerate its PostgreSQL file:

```sh
php bin/shell/php/mysqltopostgresql.php kernel/<module>/sql/mysql/<module>.sql kernel/<module>/sql/postgresql/<module>.sql
```

### 2.8 Test plan

Run the module checklists in [checklists](../checklists/) against a PostgreSQL copy of the site before switching it:
articles, products and vouchers, forum, polls, user registration (exercises `LOCK TABLE` and `nextID()`), file
upload, statistics, the admin edit screens, plus any code of your own. Run `vendor/bin/phpunit` against a throwaway
PostgreSQL database as described in [tests/README.md](../../tests/README.md).

## 3. Driver behavior that shapes the cluster design

- **One writer.** `nextID()` reads the highest ID and adds one, protected by `LOCK TABLE <table>`. PostgreSQL allows
  `LOCK TABLE` only inside a transaction block, so a code path that calls `lock()` without `begin()` fails there;
  the test plan in 2.8 finds such paths. As with MySQL, only one server may accept writes; PostgreSQL's physical
  replication guarantees that, because standbys are read-only.
- **No read/write split.** One connection per request; reads follow writes immediately. Standbys are for failover
  and backups.
- **Persistent connections.** `pg_pconnect` keeps one connection per PHP worker per database. Connections =
  PHP-FPM workers per node x nodes. Size `max_connections` accordingly, or put PgBouncer in between (section 5).
- **No prepared statements.** Queries are sent as text (`pg_send_query`), which is compatible with PgBouncer's
  transaction pooling.

## 4. Replication and high availability

### 4.1 Streaming replication

A standby replays the primary's write-ahead log (WAL) continuously:

```ini
# postgresql.conf on every member
wal_level = replica
max_wal_senders = 10
max_replication_slots = 10
hot_standby = on
wal_log_hints = on                 # lets pg_rewind resync a former primary
```

```sh
# seed a standby (PostgreSQL 15+), with a replication slot so the primary keeps WAL it still needs
pg_basebackup -h 10.0.0.21 -U replicator -D /var/lib/pgsql/data -X stream -C -S standby_db2 -R -P
```

`-R` writes `primary_conninfo` and `standby.signal`, so the standby starts streaming.

### 4.2 Synchronous replication

`synchronous_standby_names = 'FIRST 1 (db2, db3)'` with `synchronous_commit = on` makes the primary wait until one
named standby has written the WAL. A failover to that standby then loses no committed transaction. The cost is one
round trip per commit, and **writes stop** when no synchronous standby is reachable, unless the cluster manager
relaxes the setting automatically (Patroni's `synchronous_mode` does).

### 4.3 Patroni with etcd

Patroni runs next to PostgreSQL on every member, keeps a leader key in a distributed configuration store (etcd,
Consul or ZooKeeper), promotes a standby when the leader key expires, and demotes a returning old primary.

- **etcd:** three or five voters on separate machines, TLS between members and clients. Two voters cannot survive
  the loss of one; a witness machine that runs only etcd is enough as the third.
- **Patroni settings that matter:**
  ```yaml
  scope: exbasic
  name: db1
  restapi: { listen: 10.0.0.21:8008, connect_address: 10.0.0.21:8008 }
  etcd3: { hosts: 10.0.0.21:2379,10.0.0.22:2379,10.0.0.23:2379, protocol: https }
  bootstrap:
    dcs:
      ttl: 30
      loop_wait: 10
      retry_timeout: 10
      maximum_lag_on_failover: 1048576
      synchronous_mode: true
      failsafe_mode: true          # an etcd outage does not demote a healthy primary
      postgresql:
        use_pg_rewind: true
        parameters: { wal_log_hints: on, max_connections: 300 }
  postgresql:
    listen: 10.0.0.21:5432
    connect_address: 10.0.0.21:5432
    data_dir: /var/lib/pgsql/data
    authentication:
      replication: { username: replicator, password: ... }
      superuser:   { username: postgres,   password: ... }
  ```
- With `ttl: 30` and `loop_wait: 10`, a dead primary is replaced in about 30 to 40 seconds.
- `failsafe_mode` keeps the primary running when etcd loses quorum, as long as it can reach all members through
  their REST APIs. Without it, an etcd outage demotes the primary and the site goes read-only.
- Manage with `patronictl -c /etc/patroni/patroni.yml list | switchover | failover | reinit`.

### 4.4 Routing to the primary

Each Patroni member answers `GET /primary` on its REST port with 200 only on the leader. HAProxy uses that:

```haproxy
listen pg_writer
    bind 127.0.0.1:5432
    mode tcp
    option httpchk GET /primary
    http-check expect status 200
    default-server inter 2s fall 3 rise 2 on-marked-down shutdown-sessions
    server db1 10.0.0.21:5432 check port 8008
    server db2 10.0.0.22:5432 check port 8008
    server db3 10.0.0.23:5432 check port 8008
```

Run this HAProxy on each web node (so the site uses `Server=127.0.0.1`) or on a pair of proxy hosts. Alternatives:
a virtual address moved by a Patroni callback (`on_role_change`) or by vip-manager, or a libpq multi-host string
with `target_session_attrs=read-write`, which the driver's string assembly allows
(`Server=10.0.0.21,10.0.0.22 target_session_attrs=read-write`), at the cost of a connection attempt per host when
the first is down.

## 5. Connection pooling with PgBouncer

```ini
; /etc/pgbouncer/pgbouncer.ini on each web node
[databases]
exbasic = host=127.0.0.1 port=5432 dbname=exbasic     ; the HAProxy writer port above

[pgbouncer]
listen_addr = 127.0.0.1
listen_port = 6432
auth_type = scram-sha-256
auth_file = /etc/pgbouncer/userlist.txt
pool_mode = transaction
default_pool_size = 20
max_client_conn = 500
server_reset_query =
```

- **Transaction pooling** fits Exponential Basic: it uses no prepared statements, no session advisory locks and no
  `SET` that must outlive a transaction. `LOCK TABLE` lives inside a transaction and is released at its end, so it
  stays on one server connection.
- With PgBouncer, the many persistent PHP connections become cheap client connections; PostgreSQL sees only
  `default_pool_size` per node.
- After a failover PgBouncer's server connections to the old primary fail; HAProxy's `shutdown-sessions` closes
  them and PgBouncer reconnects through HAProxy to the new primary.

## 6. Failover, switchover and split brain

- **Switchover:** `patronictl switchover --leader db1 --candidate db2`; writes pause for a few seconds; Patroni
  demotes db1 and makes it a standby of db2.
- **Failover:** automatic when the leader key expires. A former primary that comes back is rewound with `pg_rewind`
  and rejoins as a standby. Transactions it committed that never reached the new primary (possible only with
  asynchronous replication) are discarded by the rewind; Patroni can keep a copy of the old data directory if
  configured (`remove_data_directory_on_rewind_failure: false`). Review them before discarding.
- **Split brain** is prevented by the leader key in a quorum store: a primary that cannot renew the key demotes
  itself. The danger zones are an etcd cluster with an even number of voters, `failsafe_mode` combined with a
  network that partitions the REST APIs differently from etcd, and any manual `pg_ctl promote` outside Patroni.
  Never promote by hand while Patroni runs.
- What the application sees: the same as with MySQL. Requests in flight fail, sessions and carts survive (they are
  in the database), pages work again as soon as the router points at the new primary.

## 7. Migration

### 7.1 From MySQL or MariaDB with pgloader

[pgloader](https://pgloader.io) migrates schema and data in one run, but its type guesses differ from the shipped
PostgreSQL schema. Load the shipped schema first and let pgloader copy data only:

```sh
./bin/shell/db-generate.sh --skip-disclaimer --postgresql
createdb -E LATIN1 -T template0 --locale=C exbasic    # or UTF8, per the site's locale charset
psql exbasic -f update/generated/publish_postgresql.sql
pgloader --with "data only" --with "truncate" \
  mysql://exbasic:...@10.0.0.21/exbasic postgresql://exbasic:...@127.0.0.1/exbasic
```

Unquoted mixed-case names such as `eZArticle_Article` are folded to lower case by PostgreSQL in both the schema
and every query, so they match; never quote them.

### 7.2 From SQLite

Export with the script in [MySQL and MariaDB, section 8](mysql-mariadb.md#8-migrating-from-sqlite) without the
MySQL-specific first lines (PostgreSQL reads `''` escaping natively and has `replace()` and `chr()`; replace
`char(10)` with `chr(10)`), and load with `psql -v ON_ERROR_STOP=1 -1 -f export.sql`.

### 7.3 After loading

- Compare row counts per table.
- Run `ANALYZE;` so the planner has statistics.
- Run the test plan from section 2.8 against the migrated copy before switching the site.

## 8. Backup and restore

- **pgBackRest** (or Barman): full and differential backups plus continuous WAL archiving to another host or object
  storage; point-in-time recovery to any second within retention. Take backups from a standby to spare the primary.
- **Logical dumps** for portability: `pg_dump -Fc exbasic > exbasic.dump`, restored with `pg_restore -d`.
- Restore drill every quarter into a throwaway instance, with the site's staging copy pointed at it.

## 9. Checklist before going live on PostgreSQL

- [ ] Exponential Basic 2.4.0.8 or later (escaping, `LIMIT ... OFFSET`, empty strings as numbers, grouping);
      `standard_conforming_strings` left at `on`.
- [ ] Code of your own pages with `$db->limitSQL()` and escapes with `$db->escapeString()`.
- [ ] Module checklists passed on PostgreSQL, server log clean.
- [ ] Patroni with three etcd voters, `synchronous_mode` decided, `failsafe_mode` on, `use_pg_rewind` on.
- [ ] HAProxy (or VIP) follows `/primary`; PgBouncer in transaction mode; `max_connections` sized.
- [ ] Switchover rehearsed; backups with WAL archiving; restore drill done.

## Related

- [MySQL and MariaDB](mysql-mariadb.md)
- [Runtime reference](runtime-reference.md)
- [Long-term maintenance](long-term-maintenance.md)
- [Clustering index](README.md)
