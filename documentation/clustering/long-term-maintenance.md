# Long-term maintenance

**Scope.** How to keep a clustered Exponential Basic site healthy for decades: versioning and the upgrade policy,
PHP version strategy, dependency hygiene, data format migrations, keeping documentation current, and test
strategies for cluster setups. Written for the people who will maintain the site long after the people who built
it have moved on.

---

## 1. Why this matters

A site that runs for twenty years outlives several PHP major versions, at least two generations of each database
engine, the operating system release it was installed on (several times), the load balancer's configuration syntax,
and most of the people who set it up. The site survives that only if every layer can be replaced one at a time,
each replacement is a routine operation with a tested procedure, and the knowledge of why things are the way they
are is written down next to the system.

## 2. Exponential Basic versioning and upgrade policy

### 2.1 Version numbers

Exponential Basic uses four-part versions, `2.4.0.N`: the last position counts up with every maintenance release
(`2.4.0.9` is followed by `2.4.0.10`). Each release has release notes in `doc/changelogs/<version>.md` and an entry
in `documentation/CHANGELOG`; unreleased changes on the main branch are listed in `doc/changelogs/unreleased.md`.
A published version is never changed; a mistake in a release is corrected by the next release.

Sort versions numerically, never as text: `git tag -l --sort=version:refname` or `sort -V`.

### 2.2 Upgrade policy

- **Stay within a few maintenance releases of the latest.** Small steps are easy to test and to roll back; jumping
  years at once turns an upgrade into a migration project.
- **Read every release note between your version and the target**, especially sections about settings, database
  changes and behavior changes (for example 2.4.0.5 changed session start and cache headers).
- **Upgrade staging first**, with a copy of production data, and run the test plan (section 7).
- **Upgrade the cluster with the rolling deploy procedure** ([Deploying code](deploying-code.md)), with database
  changes split into expand and contract steps.
- **Keep a record** of the version each site runs, when it was upgraded, and anything special that was done.

### 2.3 Local changes

Every change to kernel files makes upgrades harder. Prefer, in order:

1. settings in `settings/override/`;
2. design templates in your own design directory;
3. your own module or extension;
4. a change contributed upstream, so the next release carries it;
5. a local patch to a kernel file, kept as a patch file in your repository with a note of why, and re-applied and
   re-tested at every upgrade.

## 3. PHP version strategy

- Exponential Basic 2.4 requires PHP 8.2 or later (`composer.json`) and is maintained against current PHP releases.
- Each PHP minor version is supported upstream for about four years (two years of active support, then security
  fixes). Plan to move to a new PHP version **once a year**, about six months after its release, and never run a
  version past its end of life.
- Procedure for a PHP upgrade in a cluster:
  1. Run the site's code through `php -l` and the test plan on the new version in staging. Watch the error log for
     deprecations; each one is a future fatal error.
  2. Install the new PHP side by side on one node (most distributions and control panels allow several PHP
     versions), switch that node's pool, drain-test-return it, and let it serve for a few days.
  3. Then the other nodes, one at a time.
  4. Keep the old PHP installed until the next deploy, for a quick rollback.
- Keep the PHP extensions the site needs (`sqlite3` or `mysqli` or `pgsql`, `mbstring`, `dom`, `iconv`, `gd` or
  ImageMagick for images) in the node build checklist.

## 4. Dependency hygiene

- `composer.lock` is committed; `vendor/` is built from it on the build node and deployed. Update dependencies
  deliberately, as a change with its own test run, not as a side effect of another change.
- Check security advisories regularly (`composer audit`) and act on them within days.
- Pin infrastructure versions (HAProxy, nginx, MariaDB, PostgreSQL, Litestream, Patroni) in configuration
  management, and upgrade them as separate, tested changes. Read their release notes; on-disk formats change
  (Litestream 0.3 to 0.5 changed its replica format).
- Prefer components with a long track record and a clear license. For each infrastructure component, know who
  maintains it and what you would replace it with if it stopped being maintained.

## 5. Data format migrations

### 5.1 Database engines

- Major upgrades of MySQL/MariaDB and PostgreSQL are routine but not automatic: MariaDB with `mariadb-upgrade`
  after installing the new server, PostgreSQL with `pg_upgrade` (or a logical replica of the new version and a
  switchover). Rehearse on a copy, with the site's test plan.
- SQLite's file format has been backward compatible since 2004 (format 4); new SQLite versions read old files. The
  WAL mode and the busy timeout behave the same across versions.
- Moving between engines (SQLite to MySQL, MySQL to PostgreSQL) is documented in
  [MySQL and MariaDB](mysql-mariadb.md#8-migrating-from-sqlite) and [PostgreSQL](postgresql.md#7-migration).

### 5.2 Character sets

Most legacy data in Exponential Basic sites is ISO-8859-1, matching the default `en_US` and `en_GB` locales. A move
to UTF-8 is a data migration: convert the stored text, change the locale's charset, test every module that stores
text. Do it as its own project, never as part of an engine move.

### 5.3 Exports for the far future

Keep, besides backups, a periodic **plain export**: the database as SQL text (`.dump`, `mysqldump`, `pg_dump
--format=plain`) and the storage as plain files. Plain text outlives every binary format and every tool version.

## 6. Documentation upkeep

- **Docs live with the code**, in the repository, reviewed in the same change. A change to settings, ports, paths,
  or procedures updates the affected page in the same commit.
- **Every page states its scope** and links to related pages; the [index](README.md) lists every page.
- **Facts are verified, not remembered.** When a page describes Exponential Basic's behavior, it names the file or
  setting it comes from, so the next maintainer can check it against the code they have.
- **Site-specific runbooks** (with real host names) are kept privately, derived from the public pages, and reviewed
  after every incident and every rehearsal.
- **Review once a year**: read every page against the running system; fix what drifted.

## 7. Test strategies for cluster setups

### 7.1 Layers of tests

| Test | What it proves | When |
|---|---|---|
| `php -l` on every changed PHP file | syntax on the target PHP version | every change |
| Module checklists (`documentation/checklists/`) on staging | the application works | every release, every PHP or engine upgrade |
| Probe each node directly (`curl --resolve`) | each node serves the site on its own | every deploy |
| Drift check (checksums of the code tree on every node) | nodes run identical code | every deploy and daily |
| Failover test (stop the primary's web server) | the load balancer moves traffic in the expected time | every quarter and after any load balancer change |
| Database switchover rehearsal | the replica can take over without data loss | twice a year |
| Restore drill | backups are complete and usable, and how long recovery takes | every quarter |
| NFS outage test on staging | mounts fail as designed (soft or hard), the site behaves as documented | after any mount change |
| Load test on staging | capacity targets hold with one node | before peak seasons and after major changes |

### 7.2 A staging cluster

Keep a staging environment with the same topology as production, even if smaller: two nodes, a load balancer, the
same database model and the same shared storage model. Many cluster bugs (cache invalidation, sessions, file
ownership, failover) do not appear on a single node.

### 7.3 Make failure normal

Run the failover test often enough that it is boring. A cluster whose failover has not been exercised for a year
should be assumed not to fail over.

## 8. People and handover

- Keep an owner list: who decides about the site, who operates it, who can be called at night.
- Keep access lists current: who has SSH, database, load balancer and backup access. Remove leavers the same day.
- A new maintainer should be able to read the [index](README.md), the site-specific runbooks and the release
  history, and perform a deploy, a failover test and a restore drill with someone watching, within their first
  weeks.

## Related

- [Deploying code](deploying-code.md)
- [Operations](operations.md)
- [Troubleshooting](troubleshooting.md)
- [Clustering index](README.md)
