# Deploying code to a cluster

**Scope.** How to change the code, templates and settings of a clustered Exponential Basic site without downtime and
without nodes drifting apart: one build source, atomic releases, node-specific files, rolling deploys with
draining, OPcache and PHP-FPM, database schema changes and the mixed-version window, and rollbacks.

---

## 1. Principles

1. **One source.** Code is changed in one place (a git repository, or one build node) and copied to every node.
   Nobody edits files on a serving node.
2. **Atomic per node.** A node serves the old release or the new release, never a mix of files from both.
3. **One node at a time.** Drain a node, update it, check it, return it, then the next. The others serve meanwhile.
4. **Runtime data is never deployed.** `var/` (database, storage, caches, logs) and `kernel/*/cache/` are excluded
   from every copy, in both directions.
5. **Node-specific files are never overwritten.** They are listed, and the deploy tool leaves them alone.
6. **Every deploy is reversible.** The previous release stays on disk until the next one is proven.

## 2. What a release contains

| Included | Excluded |
|---|---|
| `kernel/`, `lib/`, `design/`, `bin/`, `update/`, `vendor/`, `settings/*.ini`, `index*.php`, `autoload.php`, `config.php`, `composer.json`, `composer.lock`, `documentation/` | `var/` (everything), `kernel/*/cache/`, `kernel/*/*/cache/`, `.git/`, node-specific files, editor backups (`*~`, `*.orig`, `*.before-*`) |

`settings/override/` is part of the release only if it is identical on every node; otherwise its node-specific files
are listed (section 3). Secrets in it never go into a public repository.

## 3. Node-specific files

Keep a list, per site, of paths that legitimately differ between nodes. Typical entries:

```
settings/override/site.ini.append      # when the database address differs per node
exp-cluster-health.txt                 # when it names the node
.well-known/                           # certificate challenges
.user.ini                              # per-node PHP settings, if any
var/site/db/site.db                    # an empty placeholder shipped in the tree must never replace a live database
```

The deploy tool passes them as excludes (`rsync --exclude-from=node-specific.txt`) and a drift check skips them. A
path ending in `/` excludes the whole folder.

## 4. Atomic releases

### 4.1 Release directories and a symlink (preferred)

```
/var/www/example.com/
  releases/2026-12-12T1030/      complete code tree
  releases/2026-12-01T0915/      previous release, kept for rollback
  shared/var/                    runtime data, never replaced
  current -> releases/2026-12-12T1030
```

- The web server's document root is `/var/www/example.com/current`.
- Each release links `var` to `../../shared/var` (and any node-specific file to `shared/`).
- Switching is one `ln -sfn releases/<new> current.tmp && mv -T current.tmp current`: a rename, atomic on local file
  systems.
- PHP resolves the document root's symlink when a request starts; requests already running finish on the old tree.
- With OPcache, the cached path is the resolved real path, so a new release is a new set of cache entries; old ones
  age out (or reload PHP-FPM, section 6).

### 4.2 In-place sync with delayed updates

When the site's layout cannot use release directories, `rsync` can still make a sync close to atomic:

```sh
rsync -a --delete-delay --delay-updates \
  --exclude-from=/etc/exbasic/deploy-excludes.txt \
  --exclude-from=/etc/exbasic/node-specific.txt \
  build:/srv/build/example.com/ /var/www/example.com/
```

- `--delay-updates` writes every changed file to a temporary name first and renames them all at the end, so the
  window of mixed files is the rename loop, milliseconds.
- `--delete-delay` deletes removed files after the transfer.
- Add a safety limit: `--max-delete=50` refuses a sync that would delete more than 50 files (a wrong source path
  would otherwise empty the site).
- Run it as a pull on the receiving node, at low priority (`nice -n 19 ionice -c3`).

### 4.3 What never to do

- Copy files to a serving node one at a time (`scp` of a changed file): every request in between sees a partial
  release.
- Deploy with `git pull` on each node: nodes can end on different commits, and a pull that fails half-way leaves a
  mixed tree.
- Share the code tree over NFS: see [Shared files over NFS](shared-files-nfs.md#1-what-goes-on-the-share).

## 5. A rolling deploy, step by step

For each node, one at a time:

1. **Check the others serve** (the last-server rule, see
   [Load balancers](load-balancers.md#5-draining-and-maintenance)). If not, stop: do not deploy now.
2. **Drain** the node on the load balancer and wait until it has no active sessions (or 30 to 60 seconds).
3. **Copy** the release (section 4).
4. **Clear** what the release changes: `var/cache/ini/` after settings changes, `var/cache/classes/site-*.php` after
   template changes that affect anonymous pages, module view caches (`var/cache/*/cache/*` and `var/cache/*/user/cache/*`) after template
   changes of those modules.
5. **Reload PHP-FPM** gracefully (section 6).
6. **Probe the node directly**: front page 200 with the right title, one article, one product, the admin login
   page, the health endpoint.
   ```sh
   curl -s -o /dev/null -w '%{http_code}\n' --resolve www.example.com:443:10.0.0.11 https://www.example.com/
   ```
7. **Return** the node to `ready` and wait until the load balancer shows it UP.
8. Next node.

Stop the rollout at the first failed probe; the remaining nodes still run the previous release and serve.

## 6. OPcache and PHP-FPM

- With `opcache.validate_timestamps=1` (the default), OPcache rechecks files every `opcache.revalidate_freq` seconds
  (default 2). A sync is picked up within seconds, but files changed together are not picked up together.
- With `opcache.validate_timestamps=0` (faster, common in production), changed files are **never** picked up until
  PHP-FPM reloads. Every deploy must then end with a reload.
- `systemctl reload php-fpm` (or the site's pool service) is graceful: workers finish their current request and are
  replaced. Use reload, not restart.
- Release directories plus a reload give the cleanest result: the new tree has new paths, and the reload drops the
  old cache.

## 7. Database schema changes and the mixed-version window

During a rolling deploy, for a few minutes, some nodes run release N and others N+1 **against the same shared
database**. Every schema change must work with both. Use expand and contract:

| Phase | Schema change | Code |
|---|---|---|
| 1. Expand | add new tables or **nullable** columns with defaults; never rename or drop | release N+1 writes old and new, reads old (or new with fallback) |
| 2. Migrate | backfill new columns in batches | |
| 3. Switch | | release N+2 reads and writes new only |
| 4. Contract | drop old columns or tables | after every node runs N+2 and a rollback to N+1 is no longer needed |

Rules specific to Exponential Basic:

- Run schema changes from **one** place, once, before the rollout (expand) or after it (contract), with the
  database user that has `CREATE`/`ALTER`/`DROP`; the application user does not need them.
- On MySQL/MariaDB, `ALTER TABLE` on a large table can lock it; use `ALGORITHM=INSTANT` or `INPLACE` where the
  engine supports it (adding a nullable column is instant on current versions) or an online schema change tool.
- With per-node SQLite, each node's database is changed separately, when that node is drained.
- Keep the SQL in the release (`update/database/schema/<engine>/<from>_to_<to>/`) for every engine the site uses,
  and record which ones have run (a table or a file in `var/`).
- Session and statistics tables are the busiest; change them in a quiet hour.

## 8. Rollbacks

- **Code:** point `current` back at the previous release (or sync the previous build) and reload PHP-FPM, node by
  node like a deploy. Minutes.
- **Settings:** part of the release; rolled back with it. Clear `var/cache/ini/`.
- **Schema:** an expand-only change needs no rollback; the old code ignores new columns. A contract change is
  rolled back only by restoring data, which is why it runs last, after the release has proven itself.
- **Data written by the new release** stays. Design migrations so the previous release can read it.

Keep the previous release until the next deploy succeeds; keep the last few if disk allows.

## 9. Drift detection

After every deploy, and daily, compare the code tree of every node with the release:

```sh
# on each node: checksum of the code tree without runtime data and node-specific files
cd /var/www/example.com/current
find . -type f ! -path './var/*' ! -path './kernel/*/cache/*' ! -path './kernel/*/*/cache/*' \
     -print0 | sort -z | xargs -0 sha256sum | grep -v -F -f /etc/exbasic/node-specific.txt | sha256sum
```

Equal sums on all nodes mean no drift. A difference is investigated before the next deploy; usually someone edited
a file on one node, and the fix is to put the change into the source and deploy it, never to copy the edited file
to the other nodes by hand.

## 10. Composer dependencies

`vendor/` is part of the release, built once on the build node with `composer install --no-dev
--optimize-autoloader` from the committed `composer.lock`, then copied with the rest. Do not run Composer on serving
nodes: two nodes resolving at different times can end with different versions.

## Related

- [Load balancers](load-balancers.md)
- [Sessions and caching](sessions-and-caching.md)
- [Operations](operations.md)
- [Long-term maintenance](long-term-maintenance.md)
- [Clustering index](README.md)
