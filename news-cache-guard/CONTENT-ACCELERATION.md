# Content Acceleration Engine — private read-model preview

## Installation

This module is OFF by default. It is independent of Bot Guard, Worker Guard, editorial security, Post History and the full-page cache. PHP 7.4+ and WordPress 6.2+ remain supported.

1. Create a dedicated directory outside **every** web-server document root, alias, public mount and WordPress directory; owned by the PHP service account and mode 0700. Do not use uploads, a symlink, or a shared public directory.
2. In wp-config.php, define NCG_SNAPSHOT_DIR to its absolute path, e.g. /srv/private/ncg-snapshots. The plugin rejects world/group-accessible storage and paths inside known document roots. The operator must verify any additional virtual hosts/aliases.
3. Tools → Newsroom Guard → Cache & Performance → Content Acceleration Engine → Enable private snapshots. The switch is per site. Warm latest articles or clear slots using the same panel.
4. Integrate only trusted theme PHP code after reviewing the site’s access rules. No theme or REST routes are silently replaced.

## Consumer API

    $article = \NCG\SnapshotEngine::article($post_id);
    $latest_ids = \NCG\SnapshotEngine::latest(20);
    $category_ids = \NCG\SnapshotEngine::latest(20, $term_id);

Article returns a raw editorial projection (not public rendered HTML) for a currently published, non-password-protected standard post or null. Apply the theme's authorization, filtering and escaping; do not expose raw shortcodes, private membership content or untranslated data. The authoritative WP_Post is checked before returning any file data. This deliberately does not eliminate the initial post lookup, and may add I/O versus reading a warm WordPress object. Never use as a general-purpose public REST replacement.

Latest returns ordered candidate IDs, maximum 50, exact category only (not child categories), ignores sticky posts. A warm selection revalidates candidates against WordPress using a bulk query. This is not an equivalent replacement for arbitrary WP_Query, multilingual plugins, personalized feeds, or page-builder queries. An integration must explicitly opt in. On a miss, normal WP queries are used. No homepage theme currently consumes this API.

## Lifecycle and safety

- Fixed 256 SHA-256 slots per site, maximum 512 KiB per record, roughly 128 MiB worst-case plus bounded temporary/lock files. Collision is a miss, not a wrong response. This is a hot cache, not a permanent archive.
- Atomic same-directory rename, non-blocking exclusive writes, record schema/key/revision/TTL verification. Oversized, malformed, unavailable or locked storage falls back to WordPress. No public direct file route for raw snapshots; a separate approved public bundle is available below.
- Publication, edits, post cache clearing, deletion and term changes invalidate listing generation; list TTL is 30 seconds. Live post visibility and exact category membership are always checked. Failed invalidation or racing updates may temporarily omit new posts or preserve old ordering; concurrent requests cannot be guaranteed a globally consistent database snapshot.
- Raw article fields are fingerprinted against the live post; old files are never accepted for changed content. Old private bytes can remain on disk after a failed deletion or collision; they are not a public delivery mechanism.
- Coalesced WP-Cron single event warms the latest 20 articles, no full archive scan; configure system cron for reliable execution. A persistent requested/applied generation ledger and minute reconcile event retry missed warming; single-worker filesystem locking prevents overlapping warms. Inspect wp-cron externally.
- Site-specific directory and options, no new DB tables, optional Redis uses WordPress's own object cache. Never replace object-cache.php or advanced-cache.php.
- Deactivation disables the module and cancels current-site warming. Uninstall removes current-site options; the operator owns external storage. Disable the feature on each site before network-wide uninstall, remove the constant and securely delete the dedicated directory after confirming it is not shared with another installation. Existing guard settings and audit evidence are unaffected by snapshot actions.

## WP-CLI

    wp ncg snapshots status
    wp ncg snapshots warm
    wp ncg snapshots purge

Use --url for the intended multisite site. Purge invalidates and clears private slots; if enabled, warming may repopulate them. Dashboard counts occupied slots and bytes only; these are not total archived articles, hit rate, avoided SQL, or an audited speedup.

## Cache adapters and production gates

LiteSpeed continues to use the existing Purger. Breeze/Varnish retain ownership of their own cache invalidation; An optional URL-scoped Cloudflare adapter is available; do not duplicate Breeze/Cloudflare ownership. Do not enable two competing page caches. Snapshot storage is not a substitute for full-page cache. No Redis service, API token or new infrastructure is mandatory.

Before deploying, verify page-cache HITs and corrected content on each hosting stack using the existing cache-probe tooling and staging-load script. Compare native WordPress, Redis, and snapshot consumer paths for cold and warm SQL queries, origin latency, CPU, memory, and disk contention. Confirm private directories return 403/404 from all HTTP routes. Test scheduled posts, corrections, private/draft/password changes, taxonomy, simultaneous publishing and outages. Private read models require WordPress. The separate public route can serve a still-valid public lease during a database outage, then returns 503.


## Opt-in database-free public delivery

This endpoint is a separate bounded public projection, NOT raw article files, NOT a drop-in replacement for the existing theme, and NOT a full-page HTML cache. It executes standalone PHP, but never includes WordPress, opens a DB connection or performs Redis operations. It is limited to up to 50 approved recent articles and category indexes over those articles; homepage IDs are the newest 20. A full archive, rendered article HTML, pagination and personalized feeds are not provided.

1. Enable the private engine first. Define NCG_PUBLIC_SNAPSHOTS to boolean true in wp-config.php. Keep disabled on sites that cannot audit access controls.
2. Implement the ncg_snapshot_public_payload filter in a site-specific plugin. It defaults to null for EVERY post; opt in only after checking the site's membership, embargo, paywall and other visibility policies. Return a title and optional excerpt/content as already-approved public plain text. Do not export private fields, rendered shortcodes, custom meta or raw blocks without reviewing them. Password-protected, draft and private posts are always excluded by the producer.
3. Run wp ncg snapshots directory --url=<site> to identify the private site directory. In the intended vhost/PHP-FPM pool set NCG_PUBLIC_SITE_DIR to that exact directory, independent of HTTP request input. Route /news-snapshot.json to the plugin's delivery/news.json.php, using your web-server configuration. The handler defaults to 503 when the environment is missing. Never expose the directory as a static web root. Set origin rate limits and prevent other hosts/sites from invoking the handler with that environment. Keep the endpoint excluded from LiteSpeed, Breeze, Varnish and Cloudflare caching; respect no-store.
4. Run wp ncg snapshots public_refresh --url=<site>. Use a system scheduler at least every minute; monitor execution and response status. The 120-second lease is a hard upper bound even during database or worker failure. Requests during mutation or after revocation/expiry return 503. A client can fall back to the site's ordinary WordPress route when available.
5. Verify the HTTP handler returns JSON and X-NCG-Snapshot: HIT with no WordPress/SQL processing. Inspect actual server logs. Verify correction, deletion, access change, worker failure and outage on the exact host. No HTML theme is automatically changed.

Public revocation uses a per-site exclusive file lock, acquired before supported WordPress post saves/deletes and metadata operations. While held, no new public bundle is served or generated. Post-cache and taxonomy hooks also revoke after supported changes. This does not guarantee cancellation of responses already in flight or global transactions: direct SQL, external permission changes, custom importers, direct wp_publish_post calls, some term changes and external object-cache races may bypass pre-mutation hooks. Integrators must revoke before any such change and keep the HTTP route disabled until correct. The producer uses a nonblocking lock; if revocation fails, some publishing operations return 503 rather than risk old public bytes. This availability trade-off requires explicit operator acceptance. Public no-store must not be overridden by any reverse proxy. Multi-node deployments require one correctly shared, tested filesystem/locking domain; otherwise do not enable delivery.

Rollback: disable the web route and confirm no cached copies are accessible BEFORE disabling the module, removing constants, rolling back, or uninstalling. The dashboard disable and plugin deactivation attempt revocation; a hard crash, forced uninstall or external configuration change may bypass hooks. Existing leases still expire within 120 seconds. Remove private directories only after checking all sites and ownership.

## Edge adapters

Optional Cloudflare targeted purge: set NCG_CF_ZONE (32-character zone ID) and NCG_CF_TOKEN (zone-scoped Cache Purge token) in protected configuration. Never commit credentials. Only same-host HTTP(S) URLs are queued; max 30 per request, retry up to three times with exponential delay. The last attempt status is stored without credentials. This adapter is eventual, not a legal takedown guarantee; for urgent takedowns follow the provider's verified manual purge procedure. Do not configure it alongside another Cloudflare purge integration. The public snapshot endpoint must be bypassed by CDN caches even with this adapter. API: https://developers.cloudflare.com/api/resources/cache/methods/purge/.

Breeze retains ownership of its page/Varnish cache. The native breeze_purge_post_cache_urls filter augments the existing URL set with prior public permalink/category URLs when the acceleration module is enabled. Enable Breeze Auto Purge Varnish and verify the installed version invokes the filter and purges both old and new URLs. No global purge is introduced. Existing LiteSpeed URL purge adds former URL/category targets. Redis remains optional via the WP object-cache drop-in; the public handler does not need Redis.

## Benchmarks

Run wp ncg snapshots benchmark for same-process warm native/list read comparisons (p50/p95 and actual get_num_queries deltas, not claimed savings). This does not simulate HTTP, PHP-FPM or concurrency. Use existing tools/cache-probe.sh and tools/staging-load.js against staging for HTTP p50/p95/p99, cache headers and errors; collect host CPU/RSS/SQL separately. The standalone endpoint test runs without WordPress; the WordPress tests verify approved-only publication and correction lifecycle. No production metrics are supplied.

## Revised milestone ledger

M01–M07 and M09–M10: code present; M03 now has public homepage/latest IDs; M04 public category indexes cover only the bounded recent set. M08: supported mutation revocation, hard expiry and no-store endpoint; live origin/CDN and custom access changes unverified. M11/M12: native LiteSpeed and Breeze URL ownership and former URL augmentation; real plugin/hosting acceptance outstanding. M13: WP persistent object cache interoperability, not a separate Redis driver. M14: opt-in Cloudflare URL purge with mock HTTP test; credentials and zone acceptance outstanding. M15: database-free standalone JSON delivery, not literal web-server-only static file serving. M16/M17: bounded warming and durable requested/applied generation ledger with reconciliation; not a distributed per-article queue. M18/M19: dashboard and CLI management; M20: trusted PHP and standalone JSON interfaces, no actual site theme wired. M21: bounded valid-lease outage resilience; expiry fails closed, no full-site offline availability. M22/M23: filesystem locks, revision checks, single warming worker; multi-node concurrency and direct-SQL paths require validation. M24/M25: bounded storage and recovery; public bundle adds up to 2 MiB plus one temporary record. M26: per-site files/options and vhost binding, network-wide lifecycle still operator-managed. M27: CLI benchmark plus staging tools, no live benchmark evidence. M28: regression tests, including no-WP handler and mock edge API; security acceptance pending. M29: revocation, per-site deactivation and operator rollback instructions; route disable is mandatory. M30: testing ZIP pipeline; release only after final gates.

Do not mark all milestones production-complete solely because source and CI exist.
