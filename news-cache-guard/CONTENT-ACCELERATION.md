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
- Atomic same-directory rename, non-blocking exclusive writes, record schema/key/revision/TTL verification. Oversized, malformed, unavailable or locked storage falls back to WordPress. No public direct file route.
- Publication, edits, post cache clearing, deletion and term changes invalidate listing generation; list TTL is 30 seconds. Live post visibility and exact category membership are always checked. Failed invalidation or racing updates may temporarily omit new posts or preserve old ordering; concurrent requests cannot be guaranteed a globally consistent database snapshot.
- Raw article fields are fingerprinted against the live post; old files are never accepted for changed content. Old private bytes can remain on disk after a failed deletion or collision; they are not a public delivery mechanism.
- Coalesced WP-Cron single event warms the latest 20 articles, no full archive scan; configure system cron for reliable execution. This is not a durable job queue with retries. Inspect wp-cron externally.
- Site-specific directory and options, no new DB tables, optional Redis uses WordPress's own object cache. Never replace object-cache.php or advanced-cache.php.
- Deactivation disables the module and cancels current-site warming. Uninstall removes current-site options; the operator owns external storage. Disable the feature on each site before network-wide uninstall, remove the constant and securely delete the dedicated directory after confirming it is not shared with another installation. Existing guard settings and audit evidence are unaffected by snapshot actions.

## WP-CLI

    wp ncg snapshots status
    wp ncg snapshots warm
    wp ncg snapshots purge

Use --url for the intended multisite site. Purge invalidates and clears private slots; if enabled, warming may repopulate them. Dashboard counts occupied slots and bytes only; these are not total archived articles, hit rate, avoided SQL, or an audited speedup.

## Cache adapters and production gates

LiteSpeed continues to use the existing Purger. Breeze/Varnish retain ownership of their own cache invalidation; Cloudflare configuration is unchanged. Do not enable two competing page caches. Snapshot storage is not a substitute for full-page cache. No Redis service, API token or new infrastructure is mandatory.

Before deploying, verify page-cache HITs and corrected content on each hosting stack using the existing cache-probe tooling and staging-load script. Compare native WordPress, Redis, and snapshot consumer paths for cold and warm SQL queries, origin latency, CPU, memory, and disk contention. Confirm private directories return 403/404 from all HTTP routes. Test scheduled posts, corrections, private/draft/password changes, taxonomy, simultaneous publishing and outages. A database outage is not served by these PHP read models: no stale-on-outage mode is provided.

## Milestone ledger

Implemented in code: M01 module toggle, M02 private article read model, M03 latest selection API, M04 exact category selection, M05 lifecycle hooks, M06 bounded atomic writes, M07 standard post visibility checks, M09 normal WP fallback, M10 per-record generation, M16 bounded warming, M18 dashboard, M19 CLI, M24 corruption recovery, M25 bounded storage, M26 per-site isolation, M28 regression tests, M29 current-site deactivation/uninstall and operator cleanup. Tests must pass before release.

Partial: M08 private cache revocation with live visibility checks (not CDN revocation); M11 existing LiteSpeed page-purge ownership; M12 Breeze/Varnish ownership and detection; M13 existing WP object-cache interoperability; M17 coalesced cron warming (not persistent retry queue); M20 trusted PHP API (no actual theme or public REST consumer); M22 revision matching (no distributed writer consistency guarantee); M23 nonblocking writes (no distributed regeneration lock); M27 benchmark protocol (no real measurements); M30 existing build pipeline (no release yet).

Not implemented: M14 Cloudflare purge adapter, M15 static direct HTTP delivery, M21 database-outage delivery. These need actual origin/CDN/access-policy integration with a revocation design; do not expose the private raw JSON directory to achieve zero SQL.

This is an opt-in preview, not a verified zero-SQL delivery system. Full production acceptance remains incomplete.
