# Sessions and caching in a cluster

**Scope.** Where Exponential Basic keeps sessions and what that means for each cluster topology; how its caches
(page cache, module view caches, INI and class caches) behave on several nodes and how to keep them consistent;
and how to put a front cache or CDN in front of the site using the HTTP cache headers Exponential Basic sends.

**Facts used here:** [Runtime reference, sections 2 and 4](runtime-reference.md#2-sessions).

---

## 1. Sessions

### 1.1 What a session is in Exponential Basic

A session is a row in `eZSession_Session` plus its variables in `eZSession_SessionVariable`, found through the
`eZSessionCookie` cookie (40-day lifetime). The signed-in user, the cart, preferences and poll votes hang off it.
Since 2.4.0.5 a visitor gets a stored session only when something is written to it; anonymous browsing creates no
rows and no cookie.

### 1.2 Session storage options per topology

| Topology | Where sessions live | Visitor moves between nodes | Failover keeps sessions |
|---|---|---|---|
| Single node | the site's database | n/a | n/a |
| Active/passive, SQLite per node | each node's own database | no (all traffic on the primary) | no |
| Active/active, SQLite per node | each node's own database | **must not**: sticky sessions required | no |
| Any, shared MySQL/MariaDB | the shared database | yes | yes |

There is no setting to move Exponential Basic's sessions into Redis, Valkey or Memcached: they are database tables
used through the database layer. With a shared database that is exactly what a cluster needs. With per-node SQLite,
stickiness is the only way to keep a visitor's session.

### 1.3 Stickiness done right

Stick on `eZSessionCookie`, not on a cookie the load balancer inserts (an inserted cookie makes every response carry
`Set-Cookie` and therefore uncacheable). The HAProxy configuration is in
[Load balancers, section 6](load-balancers.md#6-sticky-sessions).

### 1.4 Session housekeeping

- Idle sessions (over 48 hours) are removed by the application, one new session in a thousand triggering the
  cleanup. A site with few new sessions cleans rarely; run `kernel/ezsession/admin/cron.php` daily from one node
  (see [Operations](operations.md#4-scheduled-jobs-in-a-cluster)).
- With a shared database, the cleanup is one `DELETE` on the shared tables; running it from every node at once is
  harmless but pointless.
- `site.ini [Session] ForceStart=enabled` restores the old behavior (a session row for every visitor, crawlers
  included). Leave it disabled in a cluster: it multiplies writes, defeats caching and, with per-node SQLite, makes
  every visitor sticky.

### 1.5 Session security across nodes

- The cookie has no `Secure` or `HttpOnly` attribute from the application. Add them at the web server or load
  balancer for HTTPS sites, for example in nginx with `proxy_cookie_flags eZSessionCookie secure httponly
  samesite=lax;` on the TLS front, or Apache's `Header edit Set-Cookie`.
- The session stores the client address (`SessionIP`). Behind a load balancer, make sure the nodes see the
  visitor's real address (PROXY protocol or `X-Forwarded-For` from the load balancer only), or every session
  records the load balancer's address.

## 2. The site page cache

`site.ini [site] SiteCache=enabled` (default `disabled`) stores whole pages for anonymous visitors in
`var/cache/classes/site-<md5(REQUEST_URI)>.php` for `SiteCacheTimeout` minutes (default 120).

In a cluster:

- Each node has its own page cache. The same page may be cached at slightly different times on each node; for up to
  `SiteCacheTimeout` minutes after an edit, a node can serve the old version.
- Nothing invalidates the page cache on edit; it only expires. Choose `SiteCacheTimeout` as "how stale may an
  anonymous page be after an edit", or clear `var/cache/classes/site-*.php` on every node as part of publishing
  important changes.
- Never share `var/cache/` between nodes over NFS.
- Since 2.4.0.7 only anonymous visitors without a session read and write the page cache, so a signed-in visitor
  never sees the anonymous page and vice versa.

A front cache (section 5) usually makes the site page cache unnecessary; it does the same job one step earlier,
with central invalidation.

## 3. Module view caches across nodes

With `PageCaching=enabled` in a module's section (`[eZArticleMain]`, `[eZTradeMain]`, `[eZForumMain]`,
`[eZLinkMain]`, `[eZNewsFeedMain]`, `[eZPollMain]`, `[eZQuizMain]`), rendered fragments are stored under
`var/cache/<module>/cache/` (and `var/cache/<module>/user/cache/` for some modules); code that names
`kernel/<module>/cache/` is mapped there by `eZPBFile::mapPath()`. The admin code deletes the matching files when an
editor saves, for example `eZArticleTool` removes an article's list and view caches when it is published.

### 3.1 Expiry and cluster-wide invalidation (2.4.0.8)

Two settings in `site.ini` control the caches since 2.4.0.8:

```ini
[ModuleCache]
# Seconds a module view cache file is used before it is built again. 0 = no age limit.
TTL=3600
# enabled: an edit on one node clears module view caches on every node sharing the database.
ClusterInvalidation=enabled
```

- **TTL.** A cache file older than `TTL` seconds counts as missing: `eZPBFile::file_exists()` and
  `eZCacheFile::exists()` report it as absent and remove it, so the page is rendered and stored again.
- **Generation stamp.** When a request removes a module view cache file (through `eZPBFile::unlink()` or
  `eZCacheFile::delete()`), it raises a counter in the database table `eZModuleCache_Generation` once, just before
  the kernel closes its database connection. The removal counts even when this node did not hold the file, because
  another node may. At the start of every web request each node compares the counter with the value it saw last
  (`var/cache/modulecache-generation`, local to the node). When they differ, the node removes all its module view
  cache files and its site page cache files (`var/cache/classes/site-*.php`), then remembers the new value. This
  includes the node that made the edit: an edit does not always name every cache file it makes stale (a list
  showing the article, a menu box), so every node starts from empty caches.
- **Readers.** Module code reads the cache files through `eZPBFile::file_exists()` and `eZModuleCache::resolve()`,
  so the TTL applies to all of them, including the article view and print pages, the small article list, the poll
  vote box and the news feed headlines. Files that versions before the move to `var/cache/` left in
  `kernel/<module>/cache/` are no longer read and can be removed. The poll and trade admin screens raise the stamp
  for every edit as well.
- **Cost.** One single-row `SELECT` per request and one small file read. The table is created by the first request
  of an upgraded site; new installations get it from the schema.

What this means per topology:

| Topology | Effect |
|---|---|
| Active/passive, SQLite per node | edits happen on the primary; the backup's database does not have them anyway. After re-seeding the backup its counter differs from the one it saw, so its caches are cleared at its first request |
| Active/passive, shared database | the backup sees the counter the primary raised and clears its caches at its first request after taking over |
| Active/active, shared database | every node clears its caches at its next request after an edit on any node |

**What remains.** A request that rendered a page from the old data while the edit was being saved can store that
page after the other nodes have cleared their caches; it is served until `TTL` expires. Keep `TTL` short (the
default hour, or minutes on busy editorial sites) when that matters. With `ClusterInvalidation=disabled`, or on
sites older than 2.4.0.8, caches are removed only on the node that handled the edit; then either disable
`PageCaching` and rely on a front cache, or remove the files on every node after edits
(`find var/cache/*/cache var/cache/*/user/cache -type f -delete` on each node).

Do not put the caches on NFS to "share" them: the cache files are written in place without locks, every read
becomes a network round trip, and an NFS stall stops page rendering. Exclude `var/` (which holds them) from code
deployments, so a deploy neither ships one node's caches to another nor deletes them mid-request.

## 4. INI and class caches

`var/cache/ini/` and `var/cache/classes/` hold parsed settings and similar data, rebuilt when the source file is
newer. After a settings change deployed to all nodes, each node rebuilds its own. If a node shows old settings,
clear its `var/cache/ini/` and reload PHP-FPM (OPcache also caches PHP files; see
[Deploying code](deploying-code.md#6-opcache-and-php-fpm)).

## 5. Front caches and CDNs

### 5.1 What Exponential Basic sends

| Request | `Cache-Control` | Other headers |
|---|---|---|
| Visitor with a session (signed in, session cookie, auto-login cookie, or a session started by this request) | `private, no-cache, must-revalidate` | |
| Anonymous GET/HEAD, no query string, status 200, no cookie or redirect set | `public, max-age=<AnonymousCacheMaxAge>` (default 180) | `Expires`, `Vary: Cookie` |
| Anything else (POST, query string, error, redirect) | no-cache headers sent at request start | |

### 5.2 Rules for the front cache

1. **Bypass** the cache when the request carries `eZSessionCookie` or `eZUser_AutoCookieLogin`.
2. **Do not cache** responses with `Set-Cookie`.
3. **Ignore other cookies** for the cache key (analytics cookies would otherwise split the cache per visitor), but
   keep rule 1.
4. **Never cache** the admin host.
5. Honor `Cache-Control` from the origin; do not force a TTL longer than `AnonymousCacheMaxAge`.

### 5.3 nginx front cache example

```nginx
proxy_cache_path /var/cache/nginx/example levels=1:2 keys_zone=example:50m max_size=2g inactive=10m use_temp_path=off;

map $http_cookie $exbasic_has_session {
    default 0;
    "~*(^|;\s*)(eZSessionCookie|eZUser_AutoCookieLogin)=" 1;
}

server {
    listen 443 ssl;
    http2 on;
    server_name www.example.com;
    # ... certificates ...

    location / {
        proxy_pass http://example_backend;
        proxy_cache example;
        proxy_cache_key "$scheme$host$request_uri";
        proxy_cache_bypass $exbasic_has_session;
        proxy_no_cache     $exbasic_has_session;
        proxy_ignore_headers Vary;          # the session map already separates visitors with a session
        proxy_cache_use_stale error timeout updating http_500 http_502 http_503 http_504;
        proxy_cache_background_update on;
        proxy_cache_lock on;
        add_header X-Cache-Status $upstream_cache_status always;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

- nginx does not cache responses that carry `Set-Cookie` unless told to; keep that default.
- `proxy_ignore_headers Vary` is safe only together with the session map: the response varies on `Cookie`, and the
  map is how that variation is honored without keying on every cookie.
- `proxy_cache_use_stale` serves the last good page when every node fails, a second safety net after the load
  balancer's floor.

### 5.4 Varnish example (VCL 4.1)

```vcl
sub vcl_recv {
    if (req.http.host ~ "^admin\.") { return (pass); }
    if (req.method != "GET" && req.method != "HEAD") { return (pass); }
    if (req.http.Cookie ~ "(^|;\s*)(eZSessionCookie|eZUser_AutoCookieLogin)=") { return (pass); }
    unset req.http.Cookie;       # anonymous: other cookies do not change the page
    return (hash);
}
sub vcl_backend_response {
    if (beresp.http.Set-Cookie) { set beresp.uncacheable = true; return (deliver); }
    unset beresp.http.Vary;      # handled in vcl_recv
}
```

### 5.5 CDN

A CDN in front of the load balancer follows the same rules: bypass on the two cookies, never cache `Set-Cookie`,
respect origin `Cache-Control`, and exclude the admin host. Purge by URL after important edits, or keep
`AnonymousCacheMaxAge` short (the default three minutes is a good balance). Static assets under `design/` and images
under `var/site/storage/` can be cached much longer at the CDN; set their `Cache-Control` at the web server.

### 5.6 Invalidation summary

| Layer | Invalidated by | Max staleness after an edit |
|---|---|---|
| Browser | `max-age` | `AnonymousCacheMaxAge` (anonymous only) |
| Front cache / CDN | TTL from origin, or purge | `AnonymousCacheMaxAge`, or until purged |
| Site page cache (per node) | time; cleared with the module view caches when the generation stamp changes (2.4.0.8) | `SiteCacheTimeout` minutes |
| Module view caches (per node) | deletion on the editing node; generation stamp on the other nodes (2.4.0.8) | the next request on each node, at most `[ModuleCache] TTL` (section 3) |

## Related

- [Runtime reference](runtime-reference.md)
- [Load balancers](load-balancers.md)
- [Deploying code](deploying-code.md)
- [Clustering index](README.md)
