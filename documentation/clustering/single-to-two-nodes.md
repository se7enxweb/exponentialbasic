# From a single node to two nodes, step by step

**Scope.** A complete, ordered procedure that turns one Exponential Basic server into an active/passive pair behind
a load balancer, with either per-node SQLite or a shared MySQL/MariaDB database, shared uploaded files, and a tested
failover. Each step has a check; do not start the next step until the check passes.

**Example hosts** (see [Overview](overview.md#6-a-reference-two-node-deployment)): `web1` (10.0.0.11, the existing
server), `web2` (10.0.0.12, new), `lb1` (10.0.0.10 private, 203.0.113.10 public), `nfs1` (10.0.0.31). The site is
`www.example.com`, its admin `admin.example.com`, installed in `/var/www/example.com`, run by the user `exbasic`.

---

## Step 0. Decide and write down

Before touching a server, record in the site's operations notes:

- the topology (active/passive is assumed below);
- the database model: **per-node SQLite** or **shared MySQL/MariaDB** (see the
  [decision guide](overview.md#5-decision-guide));
- what a failover may lose (sessions, carts, recent edits with per-node SQLite);
- the maintenance window for the DNS change and the first failover test.

## Step 1. Prepare the second node identically

`web2` must match `web1` in everything the site depends on.

```sh
# On both nodes: compare the runtime
php -v
php -m | sort > /tmp/php-modules.txt          # compare the two files: sqlite3, mysqli, gd, mbstring, ...
php -i | grep -E 'memory_limit|upload_max_filesize|post_max_size|max_execution_time|date.timezone|opcache.enable'
convert -version                              # ImageMagick, used for image variations
id exbasic                                    # same uid and gid on both nodes
```

- Same PHP minor version and extensions, same `php.ini` values that matter (time zone, upload size, memory).
- Same web server configuration: the `.htaccess` rules or their nginx equivalent, the user and admin host names.
- The same site user with the **same numeric uid and gid** on both nodes. Shared files over NFS and copied trees
  depend on it.
- Clocks synchronized (chrony or systemd-timesyncd). Session expiry, page cache timeouts and log correlation use
  the local clock.

**Check:** the two `php -m` lists and the `php -i` lines are equal.

## Step 2. Copy the code

Copy everything except runtime data:

```sh
# On web2, pulling from web1 (as root or the site user)
rsync -aH --numeric-ids \
  --exclude 'var/' --exclude 'kernel/*/cache/' --exclude 'kernel/*/*/cache/' \
  --exclude '.git/' \
  web1:/var/www/example.com/ /var/www/example.com/
```

Then create the runtime folders with the right ownership:

```sh
cd /var/www/example.com
install -d -o exbasic -g exbasic -m 0775 var/cache var/log var/tmp var/site/db var/site/storage
```

**Check:** `cd /var/www/example.com && php -l index.php` passes, and the file count outside `var/` matches `web1`.

## Step 3. Settings per node

All nodes share `settings/override/site.ini.append`, except values that name the node's own resources. With
per-node SQLite nothing differs. With a shared database, each node may point at its own local proxy
(`Server=127.0.0.1`, see [MySQL and MariaDB](mysql-mariadb.md#13-reaching-the-writer)) or at the same writer address.

Keep a list of node-specific files; the deployment tool must never overwrite them (see
[Deploying code](deploying-code.md#3-node-specific-files)). Typical entries:

```
settings/override/site.ini.append     # only if it differs per node
exp-cluster-health.txt                # if it names the node
```

## Step 4. The database

### 4a. Per-node SQLite

1. Put the site in maintenance or stop writes for a moment (stop PHP-FPM for the site, or block POST at the web
   server).
2. Make a consistent copy on `web1` with SQLite's backup API, never with `cp` of a live file:
   ```sh
   sqlite3 var/site/db/site.db ".backup '/var/www/example.com/var/tmp/site-copy.db'"
   sqlite3 var/tmp/site-copy.db "PRAGMA integrity_check;"     # must print: ok
   ```
3. Transfer it to `web2` into `var/site/db/site.db`, owned by `exbasic`, mode 0640 or 0660. Do not copy `-wal` or
   `-shm` files; the backup file is self-contained.
4. Resume writes on `web1`.
5. Set up continuous replication of `web1`'s database off-site with Litestream (see
   [SQLite](sqlite.md#4-replication-with-litestream)). `web2` keeps its own copy and its own replication if it ever
   becomes the primary.

From now on the two files diverge: sessions, carts, statistics and any edit made on `web1` are not on `web2`. That
is the accepted trade-off of this model.

### 4b. Shared MySQL/MariaDB

1. Build the database server (or primary/replica pair) first: [MySQL and MariaDB](mysql-mariadb.md).
2. If the site currently runs on SQLite, migrate: [MySQL and MariaDB, migration](mysql-mariadb.md#8-migrating-from-sqlite).
3. Point `web1` at it and verify the site. Then point `web2` at it.

**Check:** sign in to the admin on `web1`, edit an article title, then request the article directly from `web2`
(see step 7 for how): with a shared database the change is visible (after the module cache, see
[Sessions and caching](sessions-and-caching.md#3-module-view-caches-across-nodes)).

## Step 5. Shared uploaded files

`var/site/storage` must be the same on both nodes. Choose one:

- **NFS** (recommended for two or more nodes that both accept uploads): [Shared files over NFS](shared-files-nfs.md).
- **One-way sync** (active/passive where only the primary accepts uploads): a timer on `web2` pulls
  `var/site/storage/` from `web1` every few minutes with `rsync -aH --numeric-ids` (no `--delete` until you have
  proven it safe). Files uploaded in the last minutes before a failover are missing on `web2`.

**Check:** upload an image in the admin on `web1`; it is byte-identical on `web2`
(`sha256sum` on both).

## Step 6. Health endpoint

The load balancer needs to ask each node "can you serve this site?" without depending on luck. Put a static file
in the document root of every node:

```sh
echo "exp-cluster-health www.example.com" > /var/www/example.com/exp-cluster-health.txt
```

Allow it through the rewrite rules (the shipped `.htaccess` routes unknown paths to `index.php`; add a `RewriteCond
%{REQUEST_URI} !^/exp-cluster-health\.txt$` before the rule, or an nginx `location =` block). Whether to check only
the web server or also PHP and the database is discussed in
[Load balancers](load-balancers.md#2-what-a-health-check-must-prove).

**Check:** `curl -s --resolve www.example.com:443:10.0.0.12 https://www.example.com/exp-cluster-health.txt`
prints the line from each node.

## Step 7. Verify each node on its own

Before any traffic moves, every node must serve the real site by itself:

```sh
for ip in 10.0.0.11 10.0.0.12; do
  curl -s -o /dev/null -w "$ip %{http_code} %{size_download}\n" \
       --resolve www.example.com:443:$ip https://www.example.com/
  curl -s --resolve www.example.com:443:$ip https://www.example.com/ | grep -o '<title>[^<]*</title>'
done
```

Both answer 200 with the site's title. Also open an article, a product list, an image, and sign in on the admin
host of each node.

## Step 8. Load balancer

Configure the load balancer with `web1` as the active server and `web2` as `backup`, with health checks on the
endpoint from step 6. The complete HAProxy and nginx configurations are in
[Load balancers](load-balancers.md#31-worked-example-haproxy-activepassive). Pass the client address to the nodes
(PROXY protocol or `X-Forwarded-For`, trusted only from the load balancer).

**Check:** through the load balancer's address (`--resolve www.example.com:443:203.0.113.10`), the site answers
200, and the HAProxy statistics page shows `web1` UP and `web2` UP (backup).

## Step 9. Certificates

Every place that terminates TLS needs the certificate. Usually TLS ends at the load balancer and the nodes are
reached over a private network (or re-encrypted, see [Operations](operations.md#8-security)). If nodes also
terminate TLS, renew the certificate in one place and distribute it; with the site's DNS pointing at the load
balancer, an HTTP-01 challenge reaches whichever node the load balancer chooses, so either route
`/.well-known/acme-challenge/` to the renewing node or use DNS-01.

## Step 10. DNS

Lower the TTL of the site's records to 300 seconds a day ahead. Then point `www.example.com` and
`admin.example.com` at the load balancer. Keep the old address answering for a TTL period.

**Check:** `dig +short www.example.com @1.1.1.1` and `@8.8.8.8` return the load balancer's address.

## Step 11. Test the failover, then the failback

Do this in a quiet hour, and before you need it.

1. Watch: `watch -n1 'curl -s -o /dev/null -w "%{http_code}\n" https://www.example.com/'` from outside.
2. Take `web1` out the way a real failure would: stop its web server (`systemctl stop nginx` or `httpd`).
3. Within the health check's `fall x inter` (for example 3 x 2 s = 6 s) HAProxy marks `web1` DOWN and sends traffic
   to `web2`. Note the seconds of errors you saw.
4. Start `web1` again. After `rise x inter` it is UP and takes the traffic back.
5. Record the results (time to fail over, errors seen, what was lost) in the operations notes.

With per-node SQLite, sign in before the test: after the failover you are signed out (expected). With a shared
database you stay signed in.

## Step 12. Operate

From now on:

- deploy code only with the procedure in [Deploying code](deploying-code.md), never by editing one node;
- run scheduled jobs on one node only (see [Operations](operations.md#4-scheduled-jobs-in-a-cluster));
- run the restore drill from [Operations](operations.md#6-restore-drills) every quarter.

## Rollback of the whole change

Until DNS moved (step 10), nothing visible changed: remove `web2`. After DNS moved, point the records back at
`web1`'s own address; the load balancer can stay in place with `web1` alone.

## Related

- [Overview and decision guide](overview.md)
- [Load balancers](load-balancers.md)
- [SQLite in a cluster](sqlite.md)
- [Shared files over NFS](shared-files-nfs.md)
- [Clustering index](README.md)
