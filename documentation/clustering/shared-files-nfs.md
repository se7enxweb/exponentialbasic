# Shared files over NFS

**Scope.** How to share Exponential Basic's uploaded files (`var/site/storage`) between nodes with NFSv4: what goes
on the share and what never does, the export and mount options, ownership and uid mapping, failure modes (stale
handles, hard and soft mounts, missing mounts) and how to make them fail safely, plus the alternatives (one-way
sync, object storage).

**Example hosts:** NFS server `nfs1` (10.0.0.31), clients `web1` (10.0.0.11) and `web2` (10.0.0.12), all on a
private network. Site root `/var/www/example.com`, site user `exbasic`.

---

## 1. What goes on the share

| Path | On NFS? | Reason |
|---|---|---|
| `var/site/storage/` (`ezimagecatalogue/`, `ezimagecatalogue/variations/`, `ezfilemanager/`, `ezmediacatalogue/`) | **yes** | uploaded content must be identical on every node |
| `var/site/import/` | optional | only if imports run on more than one node |
| `var/site/db/` (SQLite) | **never** | locking and shared memory do not work across hosts: [SQLite](sqlite.md#2-never-over-nfs) |
| `var/cache/` (page, module view, INI, class caches) | **never** | high churn, rebuilt on demand, written in place without locks; over NFS every page pays network latency, and two nodes overwrite each other's files |
| `kernel/<module>/cache/` (used by no current code; 2.4 maps these paths to `var/cache/<module>/`) | **never** | same as above |
| `var/log/` | **never** | appends from several hosts interleave; a stalled mount blocks every request that logs |
| sessions | n/a | in the database, not in files |
| code (`kernel/`, `lib/`, `design/`, `vendor/`) | **never** | every request reads dozens of files; OPcache revalidation over NFS is slow, and a stalled mount stops the whole site; deploy code to local disk |

The share holds **content**. Everything that can be rebuilt, everything that changes on every request, and
everything with its own locking stays local.

## 2. How Exponential Basic writes uploaded files

- An upload is moved into `var/site/storage/<catalogue>/` with `move_uploaded_file()` or `copy()`, under the PHP
  temporary name it received (`php<random>.<ext>`). The database row stores that name.
- Image variations (resized copies) are created the first time a size is requested, by ImageMagick `convert`
  writing directly to `var/site/storage/ezimagecatalogue/variations/`, and recorded in
  `eZImageCatalogue_ImageVariation`.
- No file locks are used. Two nodes asked for the same new variation at the same moment both run `convert` and
  write the same file; the result is the same image, but a reader on a third request can, for a moment, see a
  partly written file. This is harmless for images that are re-requested and is the reason not to put anything with
  stricter needs on the share.
- File downloads (`/filemanager/filedownload/...`) read through PHP.

Because the database stores the file names, **the database and the share must agree**. With a shared database
this is automatic. With per-node SQLite, a file uploaded on the primary exists on the share for everyone, but the
backup node's database does not reference it (see [SQLite, failover](sqlite.md#31-what-a-failover-means)).

## 3. The NFS server

### 3.1 Storage and export

Use a dedicated file system or dataset for the export (on ZFS: one dataset with `atime=off`, `xattr=sa`,
`acltype=posixacl`, `compression=lz4`), so it has its own quota and snapshots.

`/etc/exports`:

```
# NFSv4 pseudo root, read-only
/srv/nfs                 10.0.0.11(ro,fsid=0,root_squash,sec=sys,no_subtree_check) 10.0.0.12(ro,fsid=0,root_squash,sec=sys,no_subtree_check)
# the site's storage: every writer becomes the same uid/gid
/srv/nfs/example-storage 10.0.0.11(rw,sync,all_squash,anonuid=2900,anongid=2900,sec=sys,no_subtree_check) 10.0.0.12(rw,sync,all_squash,anonuid=2900,anongid=2900,sec=sys,no_subtree_check)
```

- List client addresses explicitly. Never `*`, never a public address.
- `sync`: the server acknowledges a write only after it is on stable storage. `async` is faster and loses
  acknowledged writes on a server crash.
- With an explicit `fsid=0` pseudo root, each exported subdirectory must be its own mount point (a dataset or a
  bind mount); otherwise it is served with the pseudo root's read-only options.

Restrict the server to NFSv4.1 and 4.2 over TCP (`/etc/nfs.conf`: `[nfsd] vers3=n`, `vers4.0=n`, `udp=n`) and bind
it to the private address. NFSv4 needs only TCP port 2049; `rpcbind` (111) and the side ports are needed only for
NFSv3 and must be closed to the internet in any case.

### 3.2 Transport security

NFS with `sec=sys` trusts the client's claimed uid and sends data in clear text. Run it only on a private network,
or over an encrypted mesh such as WireGuard between the nodes, and firewall 2049 to the clients' addresses.
Kerberos (`sec=krb5p`) encrypts and authenticates but adds a KDC as a critical dependency; most two- or three-node
clusters are better served by WireGuard.

## 4. Ownership and uid mapping

The classic NFS problem: files carry numeric uids and gids. If `exbasic` is uid 1001 on `web1` and 1004 on `web2`,
each node sees the other's files as owned by a stranger and cannot rewrite them.

Two working approaches:

1. **Squash everything to one service identity** (recommended). The export uses `all_squash,anonuid=2900,
   anongid=2900`. Whoever writes, the file belongs to 2900 on the server. Create a group `exshare` (gid 2900) on
   every node and add the site users to it, or simply give the shared directory group-write and setgid:
   ```sh
   # on the server, once
   install -d -o 2900 -g 2900 -m 2775 /srv/nfs/example-storage
   setfacl -d -m g::rwx /srv/nfs/example-storage
   ```
   Files are readable and writable by every node regardless of local uids.
2. **Identical uids everywhere.** Create the site user with the same uid and gid on every node and on the server,
   and use `root_squash` only. Simple, but one node created with a different uid breaks it silently.

NFSv4 also maps names through `idmapd`: set the same `Domain` in `/etc/idmapd.conf` on server and clients, or files
show as `nobody`.

When copying existing files onto the share, keep numeric ids, ACLs and extended attributes:
`rsync -aHAX --numeric-ids`. A copy without `-A` can drop the default ACL that keeps new files group-writable.

## 5. Mounting on the nodes

### 5.1 Mount options

`/etc/fstab` on each node:

```
10.0.0.31:/example-storage  /mnt/example-storage  nfs4  vers=4.2,proto=tcp,hard,timeo=600,retrans=2,noatime,_netdev,nofail,x-systemd.automount,x-systemd.mount-timeout=20,x-systemd.idle-timeout=600  0 0
```

and the site's storage path points at it with a symbolic link:

```sh
ln -s /mnt/example-storage /var/www/example.com/var/site/storage
```

| Option | Why |
|---|---|
| `vers=4.2,proto=tcp` | current protocol, integrated locking and leases, one port |
| `hard` or `soft` | see 5.2: decide deliberately |
| `timeo=600,retrans=2` | `timeo` is in tenths of a second: 60 s per try, so a dead server is noticed in minutes with `hard`; lower `timeo` with `soft` |
| `noatime` | no write for every read |
| `_netdev` | mount after the network is up |
| `nofail` | the node boots even if the server is down |
| `x-systemd.automount` | mounted on first access, so boot never waits for the share |
| never `nocto` | close-to-open consistency is what makes a file written on one node visible on another when opened |
| no `actimeo=0` | disabling attribute caching makes every `stat()` a round trip; the defaults are fine for content files |

### 5.2 Hard or soft

| | `hard` | `soft` |
|---|---|---|
| Server unreachable | I/O blocks until it returns; processes wait in uninterruptible sleep (`D` state) | I/O fails with `EIO` after `timeo x retrans` |
| PHP worker touching a file | hangs; PHP-FPM workers pile up until the pool is exhausted, the node stops answering | the request gets an error (broken image, failed upload) and the worker is free |
| Data safety | a write in flight is retried until it succeeds | a write in flight can be lost or partially applied |
| Recovery | automatic when the server returns | automatic; failed requests are gone |

For uploaded images and files served to visitors, **`soft` with a short timeout** keeps the site answering when the
NFS server fails (pages render, images are broken until it returns). **`hard`** protects uploads in progress but
turns an NFS outage into a site outage. Pick one per site and write down why. If you choose `soft`, use for example
`soft,timeo=100,retrans=2` (about 30 seconds before an error).

### 5.3 The error-on-missing-mount rule

A mount point that is empty because the mount failed looks exactly like an empty directory. Software that creates
what it does not find will happily write to the local disk under the mount point, and those files disappear from
view when the mount comes back. Exponential Basic creates missing directories in some paths (the SQLite database
directory, cache directories), and an upload into an unmounted storage directory would land on local disk.

Rules:

1. **Mount on a dedicated mount point** (`/mnt/example-storage`) and link the site's path to it; do not mount
   directly over `var/site/storage`. If the mount is missing, the link points into an empty automount directory or
   at nothing, which fails instead of silently filling the local disk.
2. **Make the bare mount point unwritable**: before the first mount, `chattr +i /mnt/example-storage` (on file
   systems that support it) or `chmod 000` and root ownership, so nothing can be written there while unmounted.
3. **Put a marker file on the share** (`/mnt/example-storage/.exp-share-marker`) and have the node's health check or
   monitoring test for it. A node without the marker must leave the load balancer or alert.
4. **Never let a boot depend on the share** (`nofail`, `x-systemd.automount`), and **never let a running site work
   without it** (rules 1 to 3).

### 5.4 SELinux

On distributions with SELinux enforcing, the web server needs `setsebool -P httpd_use_nfs 1` to read and write
NFS-mounted files.

## 6. Failure modes

| Symptom | Cause | Action |
|---|---|---|
| `Stale file handle` (ESTALE) | the file or directory was deleted or replaced on the server (or the export moved) while a client held a handle to it | re-open the path; for a stale mount point: `umount -l /mnt/example-storage` and let the automount mount again |
| PHP-FPM workers in `D` state, site hangs | `hard` mount, server unreachable | restore the server or network; as an emergency, `umount -f -l` and fail the site over |
| Broken images after an outage, then fine | `soft` mount returned `EIO` during the outage | nothing to repair if no upload was in progress; check uploads made in that window |
| New upload missing on another node for up to a minute | attribute cache: the directory listing on the other node is cached (`acdirmax`, default 60 s) | expected; opening the file by name revalidates it |
| Files owned by `nobody` or `4294967294` | idmapd domain mismatch, or uid not mapped | set the same `Domain` in `/etc/idmapd.conf`; or squash to one uid |
| `Permission denied` writing on one node only | uid differs between nodes and no squash; or a copy dropped the default ACL | squash to one uid (section 4); restore ACLs with `setfacl` |
| Local disk filling with "uploads" | the share was not mounted and the site wrote under the mount point | section 5.3; move the files onto the share after it is back |

## 7. Backups and replication of the share

- Snapshot the export's file system on the server (hourly, retained for days) for quick undo of deletions.
- Copy it off-site: `rsync -aHAX --numeric-ids` to a backup host, or the file system's native replication
  (`zfs send | zfs receive`), followed by a snapshot on the target.
- The NFS server is a single point of failure for the files. Making it highly available (DRBD with a floating
  address, a replicated file system, or a storage appliance) is its own project; for most sites, a fast restore
  path plus `soft` mounts is the practical answer.

## 8. Alternatives to NFS

| Alternative | How | Good for | Limits |
|---|---|---|---|
| **One-way sync** | a systemd timer on the backup node: `rsync -aH --numeric-ids web1:/var/www/example.com/var/site/storage/ /var/www/example.com/var/site/storage/` every few minutes | active/passive where only the primary takes uploads | files uploaded since the last run are missing after failover; never run it in both directions; add `--delete` only after testing |
| **Upload node + sync** | the admin host is routed to one node (see [Load balancers](load-balancers.md#34-admin-host-on-the-primary-only)); a sync pushes from it to the others | active/active where visitors never upload | a visitor-facing upload feature would break it |
| **lsyncd** (inotify-triggered rsync) | event-driven one-way sync | lower delay than a timer | same direction rules; lsyncd itself must be monitored |
| **Object storage** (S3-compatible) | would need storage code in the image catalog, file manager and media catalog modules to write and read through an object storage API | large sites, many nodes, CDN delivery | Exponential Basic 2.4 stores files on a local or mounted file system; a FUSE mount of a bucket (s3fs, rclone mount) has worse consistency and locking than NFS and is not recommended for the live path |
| **Distributed file systems** (GlusterFS, CephFS) | replicated across nodes, no single server | larger clusters with storage expertise | operational complexity well beyond NFS; the same "nothing but content on it" rules apply |

## 9. Moving an existing site's storage onto NFS

1. Create and export the share (section 3), mount it on every node (section 5) with the marker file.
2. Pre-copy while the site runs: `rsync -aHAX --numeric-ids /var/www/example.com/var/site/storage/
   /mnt/example-storage/` (repeat until a pass copies little).
3. In a short window: stop uploads (admin in maintenance or drained), run a final pass, then replace the local
   directory with the link:
   ```sh
   cd /var/www/example.com/var/site
   mv storage storage.local-before-nfs
   ln -s /mnt/example-storage storage
   ```
4. Check from every node: an existing image, a new upload, an image variation, a file download.
5. Keep `storage.local-before-nfs` until the next backup cycle has proven the share; then remove it with the
   approval your change process requires.
6. Make sure the code deployment tool does not follow or replace the `storage` link (it excludes `var/`).

## Related

- [Overview and decision guide](overview.md)
- [SQLite in a cluster](sqlite.md)
- [Operations and disaster recovery](operations.md)
- [Clustering index](README.md)
