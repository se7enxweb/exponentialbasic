# SQLite in a cluster

**Scope.** When SQLite is the right database for a clustered Exponential Basic site, why its file must never be on
NFS (with the locking theory behind the rule), how to run one SQLite file per node, how to replicate it
continuously with Litestream and restore it to any point in time, what a failover means for sessions and carts,
and the advanced topics: WAL checkpoints, busy timeouts, online backups and integrity checks.

**Facts used here** about Exponential Basic's SQLite driver (WAL on connect, 30 s busy timeout, statement retries,
missing file is an error): [Runtime reference, section 1.3](runtime-reference.md#13-sqlite-driver-ezsqlite3db).

---

## 1. When SQLite is appropriate

SQLite is an excellent database for Exponential Basic when **one node writes**:

| Situation | SQLite |
|---|---|
| Single node, any size of site Exponential Basic is used for | yes |
| Active/passive, failover may show the backup's copy and lose sessions and carts | yes, one file per node |
| Demo or read-mostly site seeded from a known database, edited rarely by one person | yes, one file per node |
| Active/active where visitors or editors write (sign-in, cart, orders, forum, polls, statistics) | **no**: use a shared MySQL/MariaDB |
| Several nodes must see each other's edits within seconds | **no** |

Performance is rarely the limit. In WAL mode readers never wait for the writer, and a write transaction of
Exponential Basic takes milliseconds. What limits SQLite is that **only one process on one machine** can own the
file. Statistics are the most frequent writer (one row per page view); on a busy SQLite site set
`[eZStatsMain] PageStatistics=disabled` unless you use those reports.

## 2. Never over NFS

The SQLite database file, its `-wal` file and its `-shm` file stay on a local file system of the node that uses
them. Not on NFS, SMB/CIFS, GlusterFS, CephFS, sshfs, or a FUSE mount of object storage. This section explains why,
so the rule survives the next person who wants to "just share the file".

### 2.1 How SQLite coordinates writers

- **Rollback journal mode** (the classic mode) uses POSIX advisory record locks, `fcntl(F_SETLK)`, on fixed byte
  ranges of the database file to move through the lock states SHARED, RESERVED, PENDING and EXCLUSIVE. Correctness
  depends on the operating system granting those locks atomically and on every process seeing every write the
  moment the lock is released.
- **WAL mode** (what Exponential Basic uses) adds the `-wal` file, where commits are appended, and the `-shm`
  file, the **wal-index**: a hash table in shared memory, `mmap`ed by every connection, that says which page
  version lives where in the WAL. Readers and writers coordinate through that shared memory and through locks on
  byte ranges of the `-shm` file. Shared memory is shared between processes **on one host**; there is no protocol
  that keeps two hosts' memory maps of one file coherent. The SQLite documentation states plainly that WAL does not
  work over a network file system.

### 2.2 Why network file systems break it

1. **Locks.** NFSv3 locks go through a side protocol (NLM, `lockd` and `statd`) that is known for lost and phantom
   locks, especially across client or server restarts. NFSv4 builds locks into the protocol with **leases**: if a
   client cannot renew its lease (a network blip, a pause in the client), the server releases its locks while the
   client may still believe it holds them and keep writing. Two writers then both believe they have the database to
   themselves.
2. **Caching.** NFS clients cache data and attributes. Close-to-open consistency guarantees that a file opened
   after another client closed it sees the changes; SQLite keeps files open and reads pages in the middle of a
   transaction, so it can read a page that another host changed a moment ago.
3. **Shared memory.** Each host's `mmap` of `-shm` is its own copy. Host A appends to the WAL and updates its
   wal-index; host B never sees the update and reads stale pages, or overwrites WAL frames A still needs.
4. **Partial failures.** A `soft` mount turns a stalled server into `EIO` in the middle of a write; a `hard` mount
   blocks the PHP worker in uninterruptible sleep until the server returns. Neither is safe for a database file.

### 2.3 What corruption looks like

- `database disk image is malformed` (SQLITE_CORRUPT) on reads of some pages;
- `PRAGMA integrity_check` reporting missing pages, wrong page counts, or index entries that point nowhere;
- rows that disappear or reappear, IDs handed out twice (`nextID()` is `MAX(ID)+1`), orders attached to the wrong
  cart;
- a WAL that is "reset" while another host still had un-checkpointed frames in it: committed transactions lost
  without an error.

Corruption may stay silent for days and surface on a page few people visit. Restoring a backup from before the
corruption is often the only fix.

### 2.4 The missing-mount trap in Exponential Basic

Since 2.4.0.8 a missing database file is an error: the site answers "Database not available" with status 503,
and the full path goes to the PHP error log (on the command line: to STDERR, exit code 1). The file and its
directory are created only with `DatabaseSQLiteCreate=enabled`, which belongs in an installation, not in a running
site. Sites older than 2.4.0.8 created the directory and an **empty** database instead: on a network mount that
was not mounted, such a site started on a new empty database on the local disk under the mount point, hidden again
when the mount returned. Keep the database on local disk, and make any shared mount that the site needs fail loudly when it is
missing (see [Shared files over NFS](shared-files-nfs.md#53-the-error-on-missing-mount-rule)).

## 3. One SQLite file per node

In an active/passive pair each node owns its database file:

```
web1: /var/www/example.com/var/site/db/site.db   (primary: serves traffic, replicated off-site)
web2: /var/www/example.com/var/site/db/site.db   (backup: its own copy, used only after failover)
```

- **Seeding the backup.** Copy the primary's database to the backup with the backup API (section 6.2), never with
  `cp` or `rsync` of the live file. Re-seed after significant editorial changes if the backup must show them.
- **The deployment tool excludes `var/`.** Code pushes must never overwrite or delete a node's database. A pushed
  empty `site.db` placeholder from the code tree is a classic accident; list such files as node-specific.
- **Ownership.** The file, its directory, and the `-wal` and `-shm` files belong to the PHP user (`exbasic`). The
  directory must be writable by that user, because SQLite creates `-wal` and `-shm` next to the database.
- **Diverging data.** From the moment of seeding, each node records its own sessions, carts, statistics and edits.
  The two files are never merged: IDs overlap.

### 3.1 What a failover means

| Visitor state | After failover to the backup node |
|---|---|
| Anonymous visitor | unaffected (no session since 2.4.0.5) |
| Signed-in visitor | signed out; the `eZSessionCookie` hash is unknown in the backup's database, so a new session starts on the next write |
| Auto-login cookie (`eZUser_AutoCookieLogin`) | signs in again if the user exists in the backup's database |
| Cart in progress | lost (bound to the session) |
| Order placed on the primary | not visible on the backup; it exists only in the primary's database (and its replica) |
| Editor's change on the primary | not visible on the backup until it is re-seeded |
| Uploaded file on the primary | visible if `var/site/storage` is shared; but the database rows that reference it are on the primary only |

After the primary returns (failback), visitors who used the backup lose that session in turn. If orders or
registrations were taken on the backup during the outage, copy those rows over by hand or re-seed; plan for this
before relying on per-node SQLite for a shop.

## 4. Replication with Litestream

[Litestream](https://litestream.io) is a separate process that streams every committed WAL change of a SQLite
database to a replica location (S3-compatible object storage, SFTP, a local directory, and others), and can restore
the database to the latest state or to a point in time. Exponential Basic needs no change for it: the driver
already uses WAL mode, which Litestream requires.

This section describes Litestream 0.5 (LTX file format, released in 2025; 0.5.x is current). Version 0.3 used a
different on-disk format ("generations" and "snapshots"); replicas are not interchangeable between 0.3 and 0.5.

### 4.1 How it works

- Litestream opens the database as an ordinary SQLite client and holds a read transaction so SQLite cannot
  checkpoint past WAL frames Litestream has not copied yet.
- It copies new WAL frames, converts them into LTX files (compact, checksummed page sets with a transaction ID
  range) and uploads them to the replica about every second.
- It performs checkpoints itself, so the WAL is folded into the database once it has been replicated.
- On the replica, LTX files are compacted into larger levels over time and a full snapshot is written periodically.
  With the defaults: level-0 files are kept for minutes, compaction levels at 30 seconds, 5 minutes and 1 hour, and
  a snapshot every 24 hours. Restores are therefore fine-grained for the recent past and coarser further back.
- Next to the database it keeps a metadata folder, `.<database file name>-litestream/` (for example
  `.site.db-litestream/ltx/0/...`). Leave it alone; it is local state, not a backup, and it must not be copied to
  another node.

### 4.2 Install

Litestream is one static binary. Download a release, verify its checksum against the release's `checksums.txt`,
and install it:

```sh
VER=0.5.18
curl -fsSLO https://github.com/benbjohnson/litestream/releases/download/v$VER/litestream-$VER-linux-x86_64.tar.gz
curl -fsSLO https://github.com/benbjohnson/litestream/releases/download/v$VER/checksums.txt
grep "litestream-$VER-linux-x86_64.tar.gz" checksums.txt | sha256sum -c -
tar -xzf litestream-$VER-linux-x86_64.tar.gz -C /usr/local/bin litestream
litestream version
```

Pin the version in your configuration management and upgrade deliberately (read the release notes; test restores
after every upgrade).

### 4.3 Configure

`/etc/litestream.yml` with an S3-compatible bucket:

```yaml
logging:
  level: warn
dbs:
  - path: /var/www/example.com/var/site/db/site.db
    replica:
      url: s3://example-backups/litestream/web1/site
      # endpoint: https://s3.example-provider.com   # for S3-compatible storage other than AWS
```

Credentials go in an environment file read by the service (mode 0600), never in the YAML:

```sh
# /etc/litestream.env
LITESTREAM_ACCESS_KEY_ID=...
LITESTREAM_SECRET_ACCESS_KEY=...
```

With an SFTP target on a backup host instead (no object storage needed):

```yaml
dbs:
  - path: /var/www/example.com/var/site/db/site.db
    replica:
      url: sftp://backup@backup.example.com:22/srv/litestream/web1/site
      key-path: /etc/litestream/id_ed25519
      host-key: "ssh-ed25519 AAAA...  # the backup host's public host key, pinned"
```

Pin the host key; without it, the first connection trusts whatever answers.

Use one replica path per node and database (`.../web1/site`, `.../web2/site`). Two Litestream processes must never
write to the same replica path.

### 4.4 Run as a service

```ini
# /etc/systemd/system/litestream.service
[Unit]
Description=Litestream replication of SQLite databases
After=network-online.target
Wants=network-online.target

[Service]
EnvironmentFile=-/etc/litestream.env
ExecStart=/usr/local/bin/litestream replicate -config /etc/litestream.yml
Restart=on-failure
RestartSec=5s
TimeoutStopSec=60s   # Litestream ships what is pending when it stops
Nice=5

[Install]
WantedBy=multi-user.target
```

```sh
systemctl daemon-reload && systemctl enable --now litestream
journalctl -u litestream -f
```

Running Litestream as root next to a database owned by the site user is fine: SQLite gives new `-wal` and `-shm`
files the owner of the database file. Running it as the site user also works and is the narrower choice.

### 4.5 Restore

Restore always goes to a **new file**, never over the live database:

```sh
# latest state
litestream restore -config /etc/litestream.yml -o /var/www/example.com/var/tmp/site-restored.db \
  /var/www/example.com/var/site/db/site.db

# point in time (UTC)
litestream restore -config /etc/litestream.yml -timestamp 2026-12-01T10:30:00Z \
  -o /var/www/example.com/var/tmp/site-1030.db /var/www/example.com/var/site/db/site.db

# check what was restored
sqlite3 /var/www/example.com/var/tmp/site-restored.db "PRAGMA integrity_check;"
```

To put a restored file into service:

1. Stop writes to the site (stop its PHP-FPM pool, or put the node in maintenance on the load balancer).
2. Stop Litestream (`systemctl stop litestream`): replacing a database under a running Litestream breaks its
   stream.
3. Move the live `site.db`, `site.db-wal` and `site.db-shm` aside (rename, keep them).
4. Move the restored file into place, owned by the site user.
5. Start Litestream, then the site. Litestream notices the database changed and starts a new replication position
   (it writes a fresh snapshot).
6. Check the site and the Litestream log.

Restoring on another machine (disaster recovery) uses the same command with the same replica URL; only the
configuration file and credentials are needed.

### 4.6 Verify, regularly

A replica that was never restored is a hope, not a backup. Run a nightly job that restores the latest state to a
scratch file and compares it with the live database:

```sh
#!/usr/bin/env bash
# /usr/local/sbin/litestream-verify-site
set -euo pipefail
LIVE=/var/www/example.com/var/site/db/site.db
OUT=/var/lib/litestream-verify/site.db
mkdir -p "$(dirname "$OUT")"
rm -f "$OUT"
litestream restore -config /etc/litestream.yml -o "$OUT" "$LIVE"
[ "$(sqlite3 "$OUT" 'PRAGMA quick_check;')" = "ok" ] || { echo "FAIL quick_check"; exit 1; }
for t in $(sqlite3 "$OUT" "SELECT name FROM sqlite_master WHERE type='table' ORDER BY name;"); do
  a=$(sqlite3 "file:$LIVE?mode=ro" "SELECT COUNT(*) FROM \"$t\";")
  b=$(sqlite3 "$OUT" "SELECT COUNT(*) FROM \"$t\";")
  [ "$a" = "$b" ] || echo "note: $t live=$a restored=$b (a live site moves on between the reads)"
done
echo "PASS restore verified"
```

Run it from a systemd timer at a quiet hour with `Nice=19` and `IOSchedulingClass=idle`, and alert on failure. On
a reference deployment, a 125 MB Exponential Basic database with 299 tables restores and verifies this way in about
36 seconds.

### 4.7 What Litestream does not do

- It is **not** a cluster: the replica is not a live database another node can use.
- It does not replicate `var/site/storage`; back up uploaded files separately.
- It does not protect against a bad write: a deleted article is replicated within a second. Point-in-time restore
  is the protection, within the retention window.
- For a read-only live copy on other nodes there are FUSE-based tools (for example LiteFS) that keep one writer and
  read replicas; a replica refuses writes, and Exponential Basic writes on many GET requests (sessions, statistics),
  so such a setup must send every write to the primary, or the site stays on the primary with the replicas as hot
  standbys. Evaluate carefully before adopting one.

## 5. Advanced topics

### 5.1 WAL and checkpoints

- In WAL mode a commit appends frames to `-wal`. A **checkpoint** copies them into the database file. SQLite runs a
  passive checkpoint automatically when the WAL exceeds 1,000 pages (`wal_autocheckpoint`), unless a reader
  holds an older snapshot.
- A long-running reader (a slow export, a stuck PHP worker, Litestream before it has copied the frames) prevents the
  checkpoint from passing its snapshot, and the WAL grows. A WAL of tens or hundreds of megabytes on a busy site
  with Litestream is normal; one that only grows is not.
- Exponential Basic issues no checkpoint pragmas itself. Under Litestream do not add a cron job that runs `PRAGMA
  wal_checkpoint(TRUNCATE)`: it races Litestream's own checkpoints. Without Litestream, a nightly
  `sqlite3 site.db "PRAGMA wal_checkpoint(TRUNCATE);"` at a quiet hour keeps the WAL small.
- Watch: `ls -l var/site/db/` (size of `-wal`), and `sqlite3 site.db "PRAGMA wal_checkpoint;"` returns
  `busy|log|checkpointed` frames.

### 5.2 Busy timeouts and contention

- Only one write transaction runs at a time. A second writer waits up to the busy timeout, 30 seconds in Exponential
  Basic, then the statement is retried up to five times in PHP. A write that still fails returns an error to the
  page.
- In WAL mode a transaction that starts as a reader and later writes fails with a busy error if another writer
  committed in between (its snapshot is stale). Retrying the statement inside that transaction does not help; the
  request fails and has to be repeated. Exponential Basic's transactions are short, so this is rare.
- Symptoms of contention: slow POSTs, `database is locked` in `var/log/`, PHP-FPM workers piling up. Causes, most
  common first: page statistics on a busy site, a long admin operation (bulk import, export), an external tool
  holding a write lock (an `sqlite3` shell left open inside a `BEGIN`), Litestream unable to keep up because its
  target is slow.
- Each PHP-FPM worker opens its own connection per request. Many workers do not make SQLite faster at writing; they
  make waiting writers queue in PHP instead of in SQLite.

### 5.3 Online backups: the backup API

A database in use cannot be copied safely with `cp`, `tar` or `rsync`: the copy can catch the database file between
a commit and a checkpoint, without the WAL frames that belong to it. Use one of:

```sh
# SQLite's online backup API, page by page, consistent
sqlite3 var/site/db/site.db ".backup '/var/www/example.com/var/tmp/site-backup.db'"

# VACUUM INTO: a consistent, compacted copy (SQLite 3.27+)
sqlite3 var/site/db/site.db "VACUUM INTO '/var/www/example.com/var/tmp/site-vacuumed.db';"
```

Both produce a self-contained file with no `-wal`. Compress and ship it off the node; keep a retention of dailies,
weeklies and monthlies in addition to Litestream.

### 5.4 Integrity checks

```sh
sqlite3 "file:var/site/db/site.db?mode=ro" "PRAGMA quick_check;"      # fast, structural
sqlite3 "file:var/site/db/site.db?mode=ro" "PRAGMA integrity_check;"  # thorough, reads every page and index
sqlite3 "file:var/site/db/site.db?mode=ro" "PRAGMA foreign_key_check;" # Exponential Basic declares no foreign keys; expect nothing
```

Run `quick_check` daily (on the verify copy is enough) and `integrity_check` weekly or after any incident. Anything
other than `ok` means: stop writes, restore from the newest verified backup, and find the cause.

### 5.5 Size and housekeeping

- Sessions are cleaned automatically (idle over 48 hours). If a database predates 2.4.0.5, it may still hold
  millions of old session rows; run `kernel/ezsession/admin/cron.php` once, then `VACUUM` in a maintenance window
  (it rewrites the whole file and needs free space of the database's size).
- Statistics tables grow with traffic. Archive or trim them per your reporting needs, or disable collection.
- `PRAGMA page_count;` times `PRAGMA page_size;` is the file size; `PRAGMA freelist_count;` shows reusable pages.

### 5.6 Moving a SQLite database between nodes

1. Stop writes on the source.
2. `.backup` to a file, `integrity_check` it.
3. Transfer, place it on the target as described in section 4.5 (Litestream stopped, files aside, owned by the site
   user).
4. Update the target's Litestream configuration to its own replica path, start it.

## 6. Checklist

- [ ] Database, `-wal` and `-shm` on local disk; `DatabaseSQLitePath` ends with `/`.
- [ ] Database excluded from code deploys; empty placeholder files listed as node-specific.
- [ ] Litestream running on the serving node, replica path unique per node, host key pinned or bucket credentials
      in a 0600 file.
- [ ] Nightly restore verification with an alert.
- [ ] Daily `.backup` copies off-site with retention, in addition to Litestream.
- [ ] `PageStatistics` decided for the site's traffic.
- [ ] The consequences of failover written down and accepted (sessions, carts, orders, edits).

## Related

- [Overview and decision guide](overview.md)
- [Runtime reference](runtime-reference.md)
- [Operations and disaster recovery](operations.md)
- [MySQL and MariaDB](mysql-mariadb.md) (when a shared database is needed)
- [Clustering index](README.md)
