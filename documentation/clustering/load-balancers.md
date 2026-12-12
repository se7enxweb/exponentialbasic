# Load balancers for Exponential Basic

**Scope.** How to put HAProxy or nginx in front of two or more Exponential Basic nodes: health checks that prove the
right thing without failing every node at once, `fall` and `rise`, backup servers, pools that are never empty,
draining for maintenance, passing the client address, and sticky sessions that fit Exponential Basic's lazy
sessions. Includes complete, commented configurations.

**Example hosts:** `lb1` (public 203.0.113.10), `web1` 10.0.0.11, `web2` 10.0.0.12. Site `www.example.com`, admin
`admin.example.com`.

---

## 1. What the load balancer is responsible for

1. **Routing** each request to a node that can serve it.
2. **Detecting failure** quickly, and recovery without flapping.
3. **Never answering "no server available"** while any node could still serve.
4. **Letting operators take a node out** without dropping requests (draining).
5. **Telling the node who the visitor is** (client address, original scheme), so logs, statistics, the request
   shield and the session IP check see real addresses.

Exponential Basic itself knows nothing about the load balancer. Everything here is configuration of the load
balancer and of the nodes' web servers.

## 2. What a health check must prove

A health check answers one question per node: *should this node get traffic for this site now?*

### 2.1 Three levels of checks

| Level | Example | Proves | Fails when |
|---|---|---|---|
| TCP | connect to port 80 | the web server accepts connections | the node or web server is dead |
| Web server, site-specific | `GET /exp-cluster-health.txt`, expect `exp-cluster-health www.example.com` | the node serves **this site's document root** (not a default virtual host) | the site is switched off or misrouted on that node |
| Application | `GET /exp-health.php`, expect `exp-health OK` | PHP-FPM, the settings and the database answer | PHP workers are all busy, the database is slow or down |

A plain TCP check or "any 200" is not enough: a web server's default virtual host answers 200 for every name, so a
node where the site is gone would still get traffic.

### 2.2 The correlated-failure trap

An application-level check fails on **every node at the same moment** when the cause is shared: the database is
slow, a traffic spike fills every PHP worker, a deploy clears every cache. The load balancer then removes all nodes
and answers 503 to everyone, although every node could have served most requests a few seconds later. Short check
timeouts make it worse.

**Recommendation:**

- Route traffic on a check the **front web server answers itself** (static file or a `return 200` location): no
  PHP, no database, no disk if possible. It fails only when the node or its web server is really gone.
- Run the application check as a **watch-only** check that alerts operators but carries no traffic decision (a
  separate backend with no traffic, or the monitoring system).
- Keep a **floor**: a last-resort backup server so a backend is never empty while a node still accepts TCP
  connections (section 4).

### 2.3 Application check script (for monitoring)

Exponential Basic has no built-in health page. This script, placed in the document root as `exp-health.php`,
proves PHP, settings and database. It runs one read query.

```php
<?php
// exp-health.php: proves that PHP, the settings and the database answer.
// Use it for monitoring (a "watch" check), not as the load balancer's traffic check.
chdir( __DIR__ );
require 'autoload.php';

header( 'Content-Type: text/plain' );
header( 'Cache-Control: no-store' );

$started = microtime( true );
$db = eZDB::globalDatabase();
$rows = array();
$db->array_query( $rows, "SELECT COUNT(*) AS Users FROM eZUser_User" );
$users = isset( $rows[0] ) ? (int)( $rows[0]['Users'] ?? $rows[0][0] ?? 0 ) : 0;

if ( $users < 1 )
{
    http_response_code( 503 );
    echo "exp-health FAIL database answered without users\n";
    exit;
}
printf( "exp-health OK %s %.1f ms\n", $db->isA(), ( microtime( true ) - $started ) * 1000 );
```

- When the database cannot be reached, the drivers print an HTML error and end the request, sometimes with status
  200 (see [Runtime reference](runtime-reference.md#14-mysql-and-mariadb-driver-ezmysqldb)). That is why the check
  must **expect the text** `exp-health OK`, never only a status code.
- With SQLite, a missing database file is created empty by the driver; the user count then fails, which is the
  point of counting users instead of running `SELECT 1`.
- Allow the file through the site's rewrite rules, and restrict it to the load balancer and monitoring addresses.

## 3. HAProxy

### 3.1 Worked example: HAProxy active/passive

HAProxy 2.6 or later (the configuration below, without the TLS `bind` line, passes `haproxy -c` on HAProxy 3.x). TLS ends at the load balancer; nodes are reached over the private network on port 80 with the
PROXY protocol, so they learn the real client address.

```haproxy
global
    log /dev/log local0
    maxconn 20000
    stats socket /run/haproxy/admin.sock mode 660 level admin expose-fd listeners
    stats timeout 30s
    ssl-default-bind-options ssl-min-ver TLSv1.2

defaults
    mode    http
    log     global
    option  httplog
    option  dontlognull
    option  redispatch          # retry another server if the chosen one fails to connect
    retries 2
    timeout connect 5s
    timeout client  60s
    timeout server  120s        # long enough for the slowest admin page or export
    timeout http-request 10s
    timeout check   5s

frontend fe_web
    bind :80
    bind :443 ssl crt /etc/haproxy/certs/ alpn h2,http/1.1
    http-request redirect scheme https code 301 if !{ ssl_fc } !{ path_beg /.well-known/acme-challenge/ }
    http-request set-header X-Forwarded-Proto https if { ssl_fc }
    use_backend be_example if { req.hdr(host),field(1,:) -i www.example.com admin.example.com }
    default_backend be_unknown_host

backend be_example
    balance first                       # all traffic to the first UP server
    option httpchk
    http-check send meth GET uri /exp-cluster-health.txt ver HTTP/1.1 hdr Host www.example.com
    http-check expect string "exp-cluster-health www.example.com"
    default-server check inter 3s fastinter 1s downinter 3s fall 3 rise 2 send-proxy-v2 check-send-proxy
    server web1 10.0.0.11:80
    server web2 10.0.0.12:80 backup
    # last resort: see section 4
    # no-check: a tracking server may not run its own check (it inherits check from default-server)
    server floor_web1 10.0.0.11:80 backup no-check track be_floor/web1

backend be_floor                         # no traffic; TCP-only checks used by the floor server
    option tcp-check
    server web1 10.0.0.11:80 check inter 3s fall 3 rise 2

backend be_unknown_host
    http-request deny deny_status 404

listen stats
    bind 10.0.0.10:8404
    stats enable
    stats uri /
    stats refresh 5s
    stats admin if TRUE                 # restrict the bind address; this enables admin actions
```

On each node, the web server accepts the PROXY protocol **only from the load balancer** (nginx:
`listen 10.0.0.11:80 proxy_protocol; set_real_ip_from 10.0.0.10; real_ip_header proxy_protocol;`; Apache:
`RemoteIPProxyProtocol On` with `RemoteIPProxyProtocolExceptions` for local checks). A node that accepts the
PROXY header from anyone lets any client forge its address.

### 3.2 `fall`, `rise` and the timing of a failover

- `inter 3s fall 3`: a server that stops answering is marked DOWN after three failed checks, about 9 seconds (plus
  up to `timeout check` per check for a hung server, less for a refused connection, which fails at once).
- `fastinter 1s`: once one check failed, the next ones run every second, so DOWN arrives sooner (about 3 to 5
  seconds for a dead node).
- `rise 2`: a server that comes back needs two good checks before it receives traffic, so a node that flaps is not
  sent traffic on its first answer.
- `downinter 3s`: how often a DOWN server is checked.

Choose `fall` from what one slow moment looks like on your site: a timeout of 2 seconds and `fall 2` will take
healthy nodes out under a load spike. A check the web server answers itself can use short timeouts safely; a PHP
check cannot.

### 3.3 Backup servers

- A `backup` server gets traffic only when **no** non-backup server is UP.
- Only the **first** available backup server is used, in the order of the configuration, unless
  `option allbackups` is set. That ordering is what makes the floor (below) the very last choice.
- `balance first` with one active server is the clearest active/passive setup. For active/active, use
  `balance roundrobin` or `leastconn` and list both servers without `backup`.

### 3.4 Admin host on the primary only

In active/active with a shared database, editors can use any node. Since 2.4.0.8 an edit clears the module view
caches on every node at its next request (see
[Sessions and caching](sessions-and-caching.md#3-module-view-caches-across-nodes)); on older versions they were
cleared only on the node where the edit happened. Sending the admin host to one node still keeps uploads,
imports and an editor's view on one machine:

```haproxy
    use_backend be_example_admin if { req.hdr(host),field(1,:) -i admin.example.com }

backend be_example_admin
    balance first
    # same checks as be_example
    server web1 10.0.0.11:80 check ...
    server web2 10.0.0.12:80 check ... backup
```

## 4. Never-empty pools: the floor

When every real server is DOWN, HAProxy answers 503. That is right when every node is dead, and wrong when the
checks failed for a shared, temporary reason (section 2.2). A **floor** server is a last backup that points at a
node and is UP as long as that node accepts TCP connections:

- `server floor_web1 10.0.0.11:80 backup no-check track be_floor/web1`: tracks a TCP-only check in a backend that
  carries no traffic. `no-check` is needed when `default-server` enables `check`: HAProxy refuses a server that
  both checks and tracks.
- It is declared **last**, so it is used only when the primary and the regular backups are all DOWN.
- If the node is truly dead, the floor is DOWN too and HAProxy answers 503, which is correct.

A floor without any check (`server floor 10.0.0.11:80 backup`, no `check`) is always considered UP. It works as a
floor, but it also sends traffic to a dead node; prefer the tracked TCP check.

## 5. Draining and maintenance

| State | New connections | Existing connections and persistent visitors |
|---|---|---|
| `ready` | yes | yes |
| `drain` | no new visitors; sticky visitors still reach it | finish |
| `maint` | no | not even sticky visitors; the server is out |

```sh
# Is every other server UP? Check before you drain (the last-server rule).
echo "show servers state be_example" | socat stdio /run/haproxy/admin.sock

echo "set server be_example/web1 state drain" | socat stdio /run/haproxy/admin.sock
# wait until current sessions reach 0
echo "show stat" | socat stdio /run/haproxy/admin.sock | awk -F, '$1=="be_example" && $2=="web1" {print "scur="$5}'
# ... maintenance ...
echo "set server be_example/web1 state ready" | socat stdio /run/haproxy/admin.sock
```

**The last-server rule:** a server may leave a backend only while every other non-floor server of that backend is
UP, has a weight above zero and passes its check right now. Script this check into every tool that drains (deploy,
restart, maintenance), take a lock so two drains can never run at once, and set the server back to `ready`
automatically if the others stop serving while it is drained.

Runtime state set through the socket is lost on reload unless HAProxy uses a server-state file
(`server-state-file` and `load-server-state-from-file global`). If you use one, check it does not keep a server in
`maint` after the maintenance ended.

## 6. Sticky sessions

### 6.1 When you need them

| Database model | Sticky sessions |
|---|---|
| SQLite per node, active/passive | not needed (all traffic goes to one node) |
| SQLite per node, active/active | **required**: a session exists only in one node's database |
| Shared MySQL/MariaDB | optional; improves cache locality |

### 6.2 Stick on Exponential Basic's own session cookie

Since 2.4.0.5 an anonymous visitor has no session and no cookie until a session variable is written. Sticking on
`eZSessionCookie` therefore binds only visitors who have a session, and leaves anonymous traffic free to be
balanced and cached:

```haproxy
backend be_example
    balance roundrobin
    stick-table type string len 32 size 1m expire 3d
    stick on req.cook(eZSessionCookie)
    stick store-response res.cook(eZSessionCookie)
    server web1 10.0.0.11:80 check ...
    server web2 10.0.0.12:80 check ...
```

- `expire 3d`: the application removes sessions idle for 48 hours, so an entry older than that points at a session
  that no longer exists. (HAProxy caps `expire` at about 24.8 days; the cookie's own 40-day lifetime cannot be
  matched and does not need to be.)
- Stick tables live in memory; with two load balancers, synchronize them with a `peers` section.
- If the bound server is DOWN, the visitor moves to another server (with `option redispatch`) and, with per-node
  SQLite, starts a new session there.

### 6.3 Avoid load-balancer-inserted cookies for anonymous traffic

`cookie SRV insert` makes HAProxy add a `Set-Cookie` to responses. Exponential Basic marks an anonymous page
cacheable only when the response sets no cookie, and front caches refuse responses with `Set-Cookie`. An inserted
cookie on every response defeats anonymous page caching. If you must use it, use `cookie SRV insert indirect
nocache` and accept that pages are no longer cacheable, or restrict it to the admin backend.

## 7. nginx as the load balancer

Open-source nginx checks servers **passively**: a server is skipped for `fail_timeout` after `max_fails` failed
requests. Active health checks need NGINX Plus or a third-party module. nginx is a good choice when it already
terminates TLS on the same host; HAProxy gives better visibility and control for anything larger.

```nginx
upstream example_backend {
    server 10.0.0.11:80 max_fails=3 fail_timeout=10s;
    server 10.0.0.12:80 backup;
    keepalive 32;
}

server {
    listen 443 ssl;
    http2 on;
    server_name www.example.com admin.example.com;
    ssl_certificate     /etc/nginx/tls/example.com.crt;
    ssl_certificate_key /etc/nginx/tls/example.com.key;

    location / {
        proxy_pass http://example_backend;
        proxy_http_version 1.1;
        proxy_set_header Connection "";
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_next_upstream error timeout http_502 http_503;
        proxy_next_upstream_tries 2;
        proxy_connect_timeout 5s;
        proxy_read_timeout 120s;
    }
}
```

- `backup` cannot be combined with `hash`, `ip_hash` or `random` balancing. For sticky sessions in nginx use
  `hash $cookie_eZSessionCookie consistent;` and no backup server (active/active), which sends visitors without a
  session to a server chosen by the empty key: add `$remote_addr` to the key for them, for example with a `map`.
- `proxy_next_upstream` retries **idempotent** requests on another server; nginx does not retry a POST that was
  already sent unless `non_idempotent` is set. Leave it unset: a retried form post can create an order twice.
- On the nodes, trust `X-Forwarded-For` only from the load balancer (`set_real_ip_from 10.0.0.10;
  real_ip_header X-Forwarded-For;` in nginx, `mod_remoteip` with `RemoteIPInternalProxy` in Apache).

## 8. One load balancer is a single point of failure

Two load balancers sharing a virtual address (keepalived with VRRP), or two addresses in DNS with health-checked
failover at the DNS provider, remove it. Each adds its own failure modes (split VRRP on a broken network, DNS
caching beyond the TTL). Document which one you run and test it like a node failover.

## 9. Checklist

- [ ] Traffic check answered by the front web server, site-specific text expected.
- [ ] Application check watched by monitoring, alerting on failure.
- [ ] `fall`, `rise`, timeouts chosen from measured slow moments, not from defaults.
- [ ] A floor server, tracked by a TCP check, declared last.
- [ ] Drain tooling applies the last-server rule and restores `ready` on its own.
- [ ] Client address passed with the PROXY protocol or `X-Forwarded-For`, trusted only from the load balancer.
- [ ] Sticky sessions on `eZSessionCookie` when the database is per node and traffic is active/active.
- [ ] Failover and failback tested and timed.

## Related

- [Overview and decision guide](overview.md)
- [Sessions and caching](sessions-and-caching.md)
- [Deploying code](deploying-code.md)
- [Operations](operations.md)
- [Clustering index](README.md)
