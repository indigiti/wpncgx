# Newsroom Guard

**WordPress newsroom operations, editorial security and LiteSpeed origin protection.** This product was previously displayed as *News Cache Guard for LiteSpeed*. The existing WordPress plugin directory (`news-cache-guard`), settings keys, text domain and managed `.htaccess` markers intentionally remain unchanged for compatibility.

Testing candidate v1.4.0-rc3. Editorial enforcement remains OFF by default. See [engineering lab](engineering/README.md) and [plugin instructions](news-cache-guard/README.md). Cloudways staging acceptance is required before production enforcement.


## v1.0.6 — request-side fresh-copy protection

To address aggressive crawlers requesting fresh copies, an OFF-by-default advanced LiteSpeed `.htaccess` option `CacheIgnoreCacheControl On` is available. This encourages use of already-eligible cached articles despite request no-cache headers, without restoring the unsafe Force Public response hooks. **It applies to all visitors**, not just bots, and requires site-level cache privacy and purge validation. See [FRESH-CACHE-DEFENSE.md](news-cache-guard/FRESH-CACHE-DEFENSE.md).
