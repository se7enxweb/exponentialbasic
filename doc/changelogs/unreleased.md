# Exponential Basic: Unreleased

Changes on `main` since 2.4.0.6 that are not in a release yet.

## Changes

- Fixed: the site page cache (`site.ini [site] SiteCache=enabled`) no longer shows a signed-in visitor the
  anonymous page, with its login box, nor an anonymous visitor a page rendered for someone signed in. The cache
  is keyed only by the address, so only anonymous visitors without a session read and write it:
  - a visitor who is signed in, or carries a session cookie (`eZSessionCookie`) or an auto-login cookie, gets the
    page rendered for them and nothing is stored;
  - a page whose request started a session or set a cookie is not stored;
  - `ezpbKernelWeb::visitorHasSession()` is the one test, used by the page cache and by the HTTP cache headers
    (`sendSessionCacheHeaders()`).

## Upgrading

Replace the files: no database or configuration change is needed. Page cache files written before the upgrade
expire after `SiteCacheTimeout`; clear `var/cache/classes/site-*.php` to drop them at once.
