# Cache-first operating guide (RC5)

Use one existing HTML page-cache owner. Breeze and Varnish are the normal Cloudways stack; LiteSpeed controls are only applied inside the LiteSpeed marker. Other provider detection is advisory. Redis object caching does not replace full-page caching. Never force cache for private, logged-in, preview, password-protected, non-GET, personalized or authenticated API traffic.

The LiteSpeed client no-cache reuse switch is explicit opt-in and applies to all clients within that directory, not just crawlers. For Breeze/Varnish and Cloudflare, ask the host to confirm supported request-header and lookup policy; Newsroom Guard does not override them in PHP. Verify a warmed public URL, crawler request with no-cache headers, corrections, unpublish, feeds, sitemaps, previews and private sessions on staging. Use the development-only tools/cache-probe.sh from the repository for a low-volume probe; not included in the ZIP.

Media > Broken external image URLs generates a temporary Apache/LiteSpeed rule for a specifically approved DNS hostname and observed UUID image paths. Verify corrected image objects before applying; no automatic .htaccess mutation or database repair. The optional verified hostname setting corrects only matching WordPress-generated attachment URLs, image source and srcset entries during ordinary rendering; empty disables it. It does not rewrite stored HTML or run a library scan. Ask Cloudways to apply early Nginx/CDN handling. Audit the responsible importer/attachment metadata separately.

No new background scanner, full-table content search, SQL monitoring or automatic index changes. Identify the external security scanner via Cloudways query/stack evidence; use vendor-supported controls. Existing editorial policies and optional historical metrics remain unchanged. Diagnostics are not server resource monitoring and the overview does not fetch them.

CI archive-scale fixtures are synthetic and disposable; not a production workload forecast. Live Cloudways verification and provider cache acceptance remain mandatory before a stable release.

## RC6 adaptive mode

The Overview and Performance pages name detected active cache plugins; installation alone is not proof that cache is active. On Breeze, configured page caching, Varnish invalidation and link preloading are shown read-only. Cache-first optimisation is ON by default and avoids unused URL calculation on publishing when no LiteSpeed purge callback or configured edge consumer exists. Disable the switch to restore legacy URL calculation. No provider options or cache files are overwritten. Native cache owner remains responsible for invalidation. LiteSpeed-specific controls remain conditional and client no-cache reuse is still opt-in. For Varnish, only the host can verify or modify lookup rules before PHP.

### Varnish and Redis

Performance now explicitly lists Varnish configuration hints and the active WordPress object-cache backend. Varnish auto-purge configuration and request headers are not evidence of server availability or HITs. The low-volume cache-probe tool prints only final-response cache headers (including Via and X-Varnish). Check warmed public requests and client no-cache behaviour in Cloudways. Redis Object Cache / Object Cache Pro detection does not establish live connection for every provider; the optional administrator-triggered atomic test uses only short-lived plugin keys and the existing WordPress API. No global Redis flush, direct Redis connection, server restart, VCL modification, automatic provider configuration or background monitoring. Redis-backed rate limits, expiring counters and batched metric reads continue to use native object-cache APIs.
