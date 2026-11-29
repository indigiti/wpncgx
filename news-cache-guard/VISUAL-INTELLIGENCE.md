# Plugin Intelligence Dashboard (1.4.0-rc2)

## Scope

The dashboard is a visual monitor of Newsroom Guard itself. It is not a server-monitoring application. CPU, RAM, disk utilization, host bandwidth, global SQL diagnostics, Redis instance diagnostics, external cache HIT ratios and external host ingestion have been removed from both the presentation and telemetry paths. LiteSpeed/Breeze and persistent object-cache detection remain as plugin integration indicators, not claims of health or cache effectiveness. The existing WordPress cache controls and provider configuration are unchanged.

## Layers and dependencies

1. Operational modules: Guard, Purger, Worker Guard, Editorial, Post History, Media Policy, Snapshot Engine and public delivery. These retain their own settings and behavior. They do not depend on visual history, charts or metrics API.
2. Read adapters: VisualSource reads existing counters, configuration and snapshot diagnostics. Each adapter catches recoverable exceptions locally; unavailable observations are null, not fabricated zeros.
3. Metric contract: VisualSchema defines the numeric allowlist, bounded series and reset-aware deltas. All collected, migrated and exported rows pass through it.
4. Persistence: VisualHistory owns only monitoring options and the scheduled collection lock. No monitoring write to operational module settings. Maximum 672 records, seven days; no new database tables.
5. Composition and scheduling: VisualMetrics registers an independent optional collector and the monitoring toggle; booted after core modules. Collection errors do not intentionally alter operational settings.
6. Access: VisualAccess provides administrator-only, no-store REST reads and nonce-protected CSV/JSON exports. No host ingestion or public write route. REST errors return a bounded error response.
7. Presentation: local CSS/JS and the existing admin workspace. The server-rendered operational controls remain available if visual boot fails or JavaScript is unavailable.

The dependency direction is one-way: presentation/access → monitoring → operational read interfaces. Core enforcement failures must not be silently suppressed. This is a modular monolith, not separate processes or a guarantee against PHP fatal errors, database outages or shared-host failures.

## Usage

WordPress → Tools → Newsroom Guard → Overview. Use Dark, Light or System theme, choose widget visibility, and enable optional 15-minute historical collection (off by default). The 1h/24h/7d filters show observed history; auto refresh runs at most every minute while visible. Export CSV/JSON with administrator permissions.

Guard counters represent requests/decisions observed by the plugin, not all site traffic. Daily counters require a persistent object cache and may expire or reset. Missing measurements remain unavailable; the plugin does not fabricate traffic or saved queries. Fresh regeneration permissions are not completed cache purges. Snapshot storage is private plugin bytes, not server disk usage. The public lease reflects a readable valid bundle; disabled or expired is unavailable. Module switches reflect configuration, not proof of successful enforcement. Existing editorial audit activity remains in the original panels.

## Upgrade and rollback

The first authorized Newsroom Guard admin view or enabled scheduled sample migrates old v1.4.0-rc1 history to the plugin allowlist, removing retired host values and deleting old host import and CPU-baseline options. The old POST endpoint /wp-json/ncg/v1/visual-host-metrics no longer exists. Retire any associated external collectors, revoke their dedicated WordPress Application Passwords and remove unused NCG_METRICS_* constants from wp-config.php manually; this plugin does not edit operator configuration or credentials. If migration cannot obtain the collection lock, it retries on the next eligible request; retired fields are excluded from API and exports regardless. Existing historical plugin metrics and user theme settings are preserved; old hidden-widget preferences are filtered against current widgets.

Disable Collect historical samples to stop scheduled collection. Uninstall removes current-site monitoring options and cron; multisite administrators should manage each site separately. If a worker was forcibly interrupted, verify it is no longer running before manually clearing the ncg_visual_metrics_lock option. No automatic unsafe lock stealing.

## Acceptance

Run the existing PHP lint and regression suite, real WordPress/MariaDB tests, Chromium dashboard test and ZIP packaging. The new checks cover schema allowlisting, removed host endpoint, legacy data cleanup, independent operational modules, permissions and browser widget scope. Live hosting acceptance still needs staging: verify real persistent-object-cache counters, actual snapshot integration, scheduled collection overhead and existing cache-provider behavior. No production speedup or absolute failure isolation is claimed.
