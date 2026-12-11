<?php
/**
 * Newsroom Guard administration workspace.
 * Only runs in wp-admin: zero public-page CSS, scripts or reporting queries.
 */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

final class Dashboard {
    private const SLUG = 'newsroom-guard';
    private const LIMIT = 30;

    private static function sections(): array {
        return [
            'overview'   => ['Overview', 'dashicons-dashboard'],
            'cache'      => ['Cache & Performance', 'dashicons-performance'],
            'bots'       => ['Bot Protection', 'dashicons-shield'],
            'workers'    => ['Worker Guard', 'dashicons-admin-tools'],
            'approvals'  => ['Editorial Approvals', 'dashicons-yes-alt'],
            'audit'      => ['Publishing Audit', 'dashicons-list-view'],
            'activity'   => ['Editorial Activity', 'dashicons-clock'],
            'security'   => ['Security Intelligence', 'dashicons-warning'],
            'lock'       => ['Post Lock', 'dashicons-lock'],
            'reports'    => ['Reports', 'dashicons-chart-bar'],
            'settings'   => ['Settings & Tools', 'dashicons-admin-generic'],
            'media'      => ['Media', 'dashicons-format-image'],
            'metrics'    => ['Plugin diagnostics', 'dashicons-chart-bar'],
        ];
    }

    /** Navigation groups preserve old tab URLs and settings. */
    private static function groups(): array {
        return [
            'overview'=>['Overview','dashicons-dashboard',['overview']],
            'cache'=>['Performance','dashicons-performance',['cache','workers']],
            'bots'=>['Protection','dashicons-shield',['bots','security']],
            'media'=>['Media','dashicons-format-image',['media']],
            'approvals'=>['Editorial','dashicons-edit',['approvals','audit','activity','lock']],
            'settings'=>['Settings & Tools','dashicons-admin-generic',['settings','reports','metrics']],
        ];
    }

    public static function boot(): void {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_init', [self::class, 'redirect_legacy_pages'], 1);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('admin_post_nrg_save_modules', [self::class, 'save_modules']);
        add_action('admin_post_nrg_save_core', [self::class, 'save_core']);
        add_action('admin_post_nrg_save_lock', [self::class, 'save_lock']);
        add_action('admin_post_nrg_save_advanced', [self::class, 'save_advanced']);
        add_action('admin_post_nrg_save_media_policy', [self::class, 'save_media_policy']);
        add_action('admin_post_nrg_save_legacy_media', [self::class, 'save_legacy_media']);
        add_action('admin_post_nrg_export_events', [self::class, 'export_events']);
    }

    public static function menu(): void {
        add_management_page('Newsroom Guard', 'Newsroom Guard', 'manage_options', self::SLUG,
            [self::class, 'render']);
    }

    /**
     * Backward-compatible bookmarks redirect before WordPress sends an admin header.
     * There is exactly one Newsroom Guard settings interface. These old slugs
     * remain harmless redirects, never independent forms or menus.
     */
    public static function redirect_legacy_pages(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return;
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if ($page === self::SLUG && ($GLOBALS['pagenow'] ?? '') === 'admin.php') {
            if (!current_user_can('manage_options')) return;
            $args = [];
            foreach (['panel', 'review_id', 'after', 'before', 'actor', 'event', 'paged',
                'nrg_notice', 'nrg_review_notice', 'ncg_notice', 'ncg_cache_probe'] as $key) {
                if (isset($_GET[$key]) && is_string($_GET[$key])) {
                    $args[$key] = sanitize_text_field(wp_unslash($_GET[$key]));
                }
            }
            wp_safe_redirect(self::url(self::current_tab(), $args), 302);
            exit;
        }
        if (!in_array($page, ['news-cache-guard', 'newsroom-modules'], true)) return;
        if (!current_user_can('manage_options')) return;

        if ($page === 'newsroom-modules') {
            $dest = self::url('settings');
        } else {
            $legacy_tab = sanitize_key(wp_unslash($_GET['ncg_tab'] ?? 'cache'));
            $view = sanitize_key(wp_unslash($_GET['view'] ?? 'settings'));
            if ($legacy_tab !== 'editorial') {
                $args = ['panel'=>'advanced'];
                foreach (['ncg_notice','ncg_cache_probe'] as $key) {
                    if (isset($_GET[$key])) {
                        $args[$key] = sanitize_text_field(wp_unslash($_GET[$key]));
                    }
                }
                $dest = self::url('settings', $args);
            } else {
                $tab = ['queue'=>'approvals', 'audit'=>'audit', 'alerts'=>'security'][$view] ?? 'settings';
                $dest = self::url($tab);
            }
        }
        wp_safe_redirect($dest, 302);
        exit;
    }

    public static function assets($hook): void {
        if (!in_array($hook, ['tools_page_' . self::SLUG, 'posts_page_ncg-editorial-reviews', 'admin_page_ncg-editorial-propose'], true)) return;
        wp_enqueue_style('nrg-admin', NCG_URL . 'assets/newsroom-dashboard.css', [], NCG_VERSION);
        // WordPress dashicons are already included on most admin screens.
        wp_enqueue_style('dashicons');
        if ($hook === 'tools_page_' . self::SLUG) {
            wp_enqueue_style('ncg-visual', NCG_URL . 'assets/visual-intelligence.css', ['nrg-admin'], NCG_VERSION);
            wp_enqueue_script('ncg-visual', NCG_URL . 'assets/visual-intelligence.js', [], NCG_VERSION, true);
            wp_localize_script('ncg-visual','NCGVisual',[
                'url'=>esc_url_raw(rest_url('ncg/v1/visual-metrics')),
                'nonce'=>wp_create_nonce('wp_rest'),
                'scope'=>get_current_blog_id().':'.get_current_user_id(),
            ]);
        }
    }

    public static function url(string $tab = 'overview', array $args = []): string {
        return add_query_arg(array_merge(['page'=>self::SLUG, 'tab'=>$tab], $args), admin_url('tools.php'));
    }

    private static function current_tab(): string {
        $tab = isset($_GET['tab']) && is_string($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
        return array_key_exists($tab, self::sections()) ? $tab : 'overview';
    }

    private static function note(string $message, string $class = 'neutral'): void {
        echo '<div class="nrg-note nrg-note-' . esc_attr($class) . '">' . esc_html($message) . '</div>';
    }

    private static function chip(string $text, string $tone = 'soft'): void {
        echo '<span class="nrg-chip nrg-chip-' . esc_attr($tone) . '">' . esc_html($text) . '</span>';
    }

    private static function card_open(string $title, string $description = ''): void {
        echo '<section class="nrg-panel"><div class="nrg-panel-heading"><div><h2>' . esc_html($title) . '</h2>';
        if ($description !== '') echo '<p>' . esc_html($description) . '</p>';
        echo '</div></div>';
    }
    private static function card_close(): void { echo '</section>'; }

    public static function render(): void {
        if (!current_user_can('manage_options')) wp_die('Not authorized');
        $tab = self::current_tab();
        $items = self::sections();
        echo '<div class="wrap nrg-app"><div class="nrg-shell">';
        echo '<aside class="nrg-sidebar" aria-label="Newsroom Guard navigation">';
        echo '<a class="nrg-brand" href="' . esc_url(self::url()) . '"><span class="nrg-brand-mark">N</span><span><strong>Newsroom Guard</strong><small>Cache-first protection</small></span></a>';
        echo '<div class="nrg-nav-label">WORKSPACE</div><nav class="nrg-nav">';
        $group = 'overview';
        foreach (self::groups() as $key=>$meta) {
            if (in_array($tab,$meta[2],true)) $group=$key;
        }
        foreach (self::groups() as $key=>$meta) {
            echo '<a class="nrg-nav-link ' . ($key === $group ? 'is-active' : '') . '" href="' . esc_url(self::url($key)) . '" ' .
                ($key === $group ? 'aria-current="true"' : '') . '><span class="dashicons ' . esc_attr($meta[1]) . '" aria-hidden="true"></span><span>' .
                esc_html($meta[0]) . '</span></a>';
        }
        echo '</nav><div class="nrg-sidebar-bottom"><span class="nrg-sidebar-dot"></span> Version ' .
            esc_html(NCG_VERSION) . '<br><span>Staging verification required</span></div></aside>';
        echo '<main class="nrg-main"><header class="nrg-topbar"><div class="nrg-breadcrumb">Newsroom Guard <span>/</span> ' .
            esc_html($items[$tab][0]) . '</div><div class="nrg-top-actions">';
        echo '<span class="nrg-top-site">' . esc_html(get_bloginfo('name')) . '</span>';
        echo '<label class="ncgv-theme-label">Theme <select id="ncgv-theme" aria-label="Dashboard theme"><option value="system">System</option><option value="light">Light</option><option value="dark">Dark</option></select></label>';
        echo '<a class="nrg-small-btn" href="' . esc_url(self::url('settings',['panel'=>'updates'])) . '">GitHub updates</a>';
        echo '<a class="nrg-small-btn" href="' . esc_url(self::url('settings',['panel'=>'advanced'])) . '">Advanced controls</a>';
        echo '</div></header><div class="nrg-content">';
        if (isset($_GET['nrg_review_notice'])) self::note(sanitize_text_field(wp_unslash($_GET['nrg_review_notice'])), 'success');
        if (isset($_GET['ncg_notice'])) self::note(sanitize_text_field(wp_unslash($_GET['ncg_notice'])), 'neutral');
        if (isset($_GET['ncg_cache_probe'])) {
            $state = sanitize_key(wp_unslash($_GET['ncg_cache_probe']));
            if ($state === 'passed') self::note('Object cache atomic probe passed for this request. Cross-worker Redis testing is separate.', 'success');
            elseif ($state === 'failed') self::note('Object cache atomic probe failed; verify Redis before activating strict limits.', 'warning');
        }
        if (isset($_GET['nrg_notice'])) {
            $message = sanitize_key(wp_unslash($_GET['nrg_notice']));
            $messages = [
                'saved'=>'Settings saved successfully.',
                'htaccess_failed'=>'Settings saved, but .htaccess synchronization failed. Check server permissions.',
                'module_saved'=>'Module switches saved. Any independent MU plugin still requires separate management.',
                'confirm_required'=>'Enable editorial enforcement only after confirming your staging checks.',
                'github_saved'=>'GitHub update channel saved. Recheck releases to refresh WordPress update status.',
                'github_checked'=>'WordPress GitHub release update check completed.',
                'media_saved'=>'Media upload file types and size limit saved. The separate upload policy toggle is unchanged.',
                'legacy_media_saved'=>'Legacy media hostname saved. Existing page caches must be refreshed through their owner.',
                'legacy_media_invalid'=>'Enter a valid hostname and confirm that the destination has been verified, or leave it blank to turn correction off.',
                'media_invalid'=>'Choose at least one supported file type and a valid limit from 1 to 20,480 KB.',
            ];
            if (isset($messages[$message])) self::note($messages[$message], $message === 'saved' || $message === 'module_saved' ? 'success' : 'warning');
        }
        echo '<div class="nrg-title-block"><div class="nrg-eyebrow">CACHE-FIRST OPERATIONS</div><h1>' .
            esc_html($items[$tab][0]) . '</h1><p>' . esc_html(self::subheading($tab)) . '</p></div>';
        $children=self::groups()[$group][2];
        if (count($children)>1) {
            echo '<nav class="nrg-subnav" aria-label="Section navigation">';
            foreach ($children as $child) {
                echo '<a class="nrg-small-btn '.($child===$tab?'is-active':'').'" href="'.esc_url(self::url($child)).'" '.($child===$tab?'aria-current="page"':'').'>'.esc_html($items[$child][0]).'</a>';
            }
            echo '</nav>';
        }
        switch ($tab) {
            case 'overview': self::overview(); break;
            case 'cache': self::cache(); break;
            case 'bots': self::bots(); break;
            case 'workers': self::workers(); break;
            case 'approvals': self::approvals(); break;
            case 'audit': self::audit(false); break;
            case 'activity': PostHistory::admin_page(); break;
            case 'security': self::audit(true); break;
            case 'lock': self::lock(); break;
            case 'reports': self::reports(); break;
            case 'settings': self::settings(); break;
            case 'media': self::media_policy(); self::legacy_media_rules(); break;
            case 'metrics': self::visual_console(); break;
        }
        echo '<footer class="nrg-footer">Newsroom Guard · All activity data is sourced from this WordPress site. No sample metrics are displayed.</footer>';
        echo '</div></main></div></div>';
    }

    private static function subheading(string $tab): string {
        $copy = [
            'overview'=>'A clear, actionable view of publishing, safety and site performance.',
            'cache'=>'Maintain fast public pages while preserving strict private-cache exclusions.',
            'bots'=>'Control requests reaching PHP, scanner activity and trusted IP handling.',
            'workers'=>'Conservative Action Scheduler and SEO workload guardrails.',
            'approvals'=>'Only independent reviewers can approve editorial publication.',
            'audit'=>'Existing optional security audit and publishing evidence.',
            'activity'=>'Search by staff member, reporter, post and publication date without changing WordPress authors.',
            'security'=>'Investigate elevated-risk events using recorded evidence.',
            'lock'=>'Prevent unauthorized edits after publication without blocking necessary corrections.',
            'reports'=>'Export bounded, traceable event records for responsible review.',
            'settings'=>'Control each supported module without changing unrelated features.',
            'media'=>'Upload policies and targeted legacy media URL protection.',
            'metrics'=>'Optional plugin activity and exports. Refresh manually when needed.',
        ];
        return $copy[$tab] ?? '';
    }

    private static function tables_ready(): bool {
        global $wpdb;
        $table = Editorial::table('events');
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
        return $found === $table;
    }

    private static function stat(string $label, string $value, string $hint, string $tone = ''): void {
        echo '<div class="nrg-stat ' . esc_attr($tone) . '"><span>' . esc_html($label) . '</span><strong>' .
            esc_html($value) . '</strong><small>' . esc_html($hint) . '</small></div>';
    }

    private static function overview(): void {
        self::note('Use the existing page cache for public articles. Newsroom Guard does not install another page cache or run full-content security scans.');
        echo '<div class="nrg-columns">';
        self::card_open('Systems at a glance','Configuration only; cache HITs must be verified at the provider.');
        self::system_rows();
        self::card_close();
        self::card_open('Quick actions', 'Go directly to the next operational task');
        echo '<div class="nrg-actions">';
        foreach ([
            ['Check cache settings','cache','Prefer existing cached public content'],
            ['Media URL protection','media','Repair malformed legacy image requests'],
            ['Plugin diagnostics','metrics','Optional metrics and exports'],
            ['Review pending articles','approvals','Pending reviews and independent approval'],
            ['Inspect security events','security','Check recent high-risk activity'],
            ['Review module switches','settings','Enable or disable supported modules'],
            ['Download audit report','reports','Export event evidence with date filters']
        ] as $action) {
            echo '<a href="' . esc_url(self::url($action[1])) . '"><span><strong>' . esc_html($action[0]) .
                '</strong><small>' . esc_html($action[2]) . '</small></span><span aria-hidden="true">↗</span></a>';
        }
        echo '</div>'; self::card_close(); echo '</div>';
    }

    private static function visual_console(): void {
        if (defined('NCG_VISUAL_BOOT_FAILED') || !class_exists(VisualMetrics::class,false)) {
            self::note('Visual monitoring is unavailable. Core protection, publishing and settings remain separate.', 'warning');
            return;
        }
        echo '<section class="ncgv-console" id="ncgv-console" aria-label="Plugin intelligence">';
        echo '<div class="ncgv-head"><div><span class="ncgv-kicker">OBSERVABILITY / NEWSROOM GUARD</span><h2>Plugin intelligence</h2><p>Newsroom Guard activity only. Optional history is sampled every 15 minutes.</p></div><span id="ncgv-status" role="status">Loading metrics…</span></div>';
        echo '<div class="ncgv-controls"><label>History <select id="ncgv-period"><option value="3600">1 hour</option><option value="86400" selected>24 hours</option><option value="604800">7 days</option></select></label><button type="button" class="button" id="ncgv-refresh">Refresh</button><label><input type="checkbox" id="ncgv-auto"> Auto refresh</label>';
        echo '<a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=ncg_visual_export&format=csv'),'ncg_visual_export')).'">CSV</a>';
        echo '<a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=ncg_visual_export&format=json'),'ncg_visual_export')).'">JSON</a></div>';
        echo '<form class="ncgv-collector" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ncg_visual_settings">';
        wp_nonce_field('ncg_visual_settings');
        echo '<label><input type="checkbox" name="enabled" value="1" '.checked(VisualMetrics::enabled(),true,false).'> Collect historical samples</label> <button type="submit" class="button">Save</button></form>';
        echo '<details class="ncgv-widgets"><summary>Configure visible widgets</summary><div id="ncgv-widget-options"></div></details>';
        echo '<div id="ncgv-grid" class="ncgv-grid" aria-label="Plugin metrics"></div><div id="ncgv-timeline" class="ncgv-timeline"></div>';
        echo '<noscript>Enable JavaScript to view charts. Existing metrics, controls and reports remain available below.</noscript></section>';
    }

    private static function activity_chart(bool $ready): void {
        if (!$ready || !Editorial::on('audit')) {
            echo '<div class="nrg-empty">Audit collection is disabled or no audit table is available. No invented chart data is shown.</div>';
            return;
        }
        global $wpdb;
        $table = Editorial::table('events');
        $start = gmdate('Y-m-d 00:00:00', time()-13*DAY_IN_SECONDS);
        $data = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(created_utc) AS day, COUNT(*) AS total FROM $table WHERE created_utc >= %s GROUP BY DATE(created_utc) ORDER BY day ASC", $start), ARRAY_A);
        $counts = [];
        foreach ((array)$data as $entry) $counts[$entry['day']] = (int)$entry['total'];
        $max = max([1, ...array_values($counts)]);
        echo '<div class="nrg-chart" role="img" aria-label="Daily editorial event counts for the past fourteen days">';
        for ($i=13; $i>=0; $i--) {
            $day = gmdate('Y-m-d', time()-$i*DAY_IN_SECONDS);
            $n = $counts[$day] ?? 0;
            $height = $n ? max(5, round($n/$max*100)) : 0;
            echo '<div class="nrg-chart-day" title="' . esc_attr($day . ': ' . $n . ' events') .
                '"><div class="nrg-chart-track"><div class="nrg-chart-bar" style="height:' .
                esc_attr((string)$height) . '%"></div></div><small>' .
                esc_html(gmdate('j', strtotime($day . ' UTC'))) . '</small></div>';
        }
        echo '</div><p class="nrg-footnote">Source: saved audit events, grouped by UTC date. No traffic claims are inferred.</p>';
    }

    private static function system_rows(): void {
        $ed = Editorial::settings();
        $providers=CacheEnvironment::providers();
        $object=CacheEnvironment::object_cache();
        $rows = [
            ['Cache plugin', CacheEnvironment::provider_name($providers), null],
            ['Varnish', CacheEnvironment::varnish_hint(isset($providers['breeze/breeze.php'])), null],
            ['Automatic cache optimisation', Settings::get('cache_first',1)?'On':'Off', (bool)Settings::get('cache_first',1)],
            ['Redis / object cache', $object['label'], $object['external']],
            ['Origin protection', Modules::on('bot') && Settings::get('enabled',1) ? (Settings::get('dry_run',1) ? 'Dry run' : 'Enforcing') : 'Disabled', Modules::on('bot')],
            ['Worker Guard', Modules::on('worker') ? 'Enabled · Cron unverified' : 'Disabled · Cron unverified', null],
            ['Editorial module', !empty($ed['master']) ? 'Enabled' : 'Off by default', !empty($ed['master'])],
            ['Early Search Guard MU', defined('NCG_MU_SEARCH_GUARD_LOADED') ? 'Active independently' : 'Not installed', defined('NCG_MU_SEARCH_GUARD_LOADED')],
        ];
        echo '<div class="nrg-system-list">';
        foreach ($rows as [$label,$state,$on]) {
            echo '<div><span>' . esc_html($label) . '</span><strong>';
            if ($on === null) {
                echo '<a href="' . esc_url(self::url(in_array($label,['Cache plugin','Varnish'],true)?'cache':'workers')) . '">' . esc_html($state) . '</a>';
            } else {
                echo '<i class="nrg-led ' . ($on ? 'is-on' : '') . '" aria-hidden="true"></i>' . esc_html($state);
            }
            echo '</strong></div>';
        }
        echo '</div>';
    }

    private static function latest_events(bool $ready): void {
        if (!$ready || !Editorial::on('audit')) {
            echo '<div class="nrg-empty">Audit collection is currently off.</div>'; return;
        }
        global $wpdb;
        $table = Editorial::table('events');
        $rows = $wpdb->get_results("SELECT created_utc, action, post_id, actor_id, severity FROM $table ORDER BY id DESC LIMIT 7");
        if (!$rows) { echo '<div class="nrg-empty">No recorded events yet.</div>'; return; }
        echo '<div class="nrg-event-list">';
        foreach ($rows as $r) {
            echo '<div><span class="nrg-event-icon">•</span><span><strong>' . esc_html(str_replace('_',' ',ucwords($r->action,'_'))) .
                '</strong><small>Post #' . (int)$r->post_id . ' · User #' . (int)$r->actor_id . '</small></span><time>' .
                esc_html($r->created_utc) . ' UTC</time></div>';
        }
        echo '</div><a class="nrg-text-link" href="' . esc_url(self::url('audit')) . '">View full audit log →</a>';
    }

    private static function action_form(string $action, string $name = 'Save changes'): void {
        echo '<input type="hidden" name="action" value="' . esc_attr($action) . '">';
        wp_nonce_field($action);
        echo '<div class="nrg-form-footer"><button type="submit" class="button button-primary nrg-primary">' .
            esc_html($name) . '</button></div>';
    }

    private static function checkbox(string $name, string $label, bool $value, string $detail = ''): void {
        echo '<label class="nrg-setting"><span><strong>' . esc_html($label) . '</strong>';
        if ($detail !== '') echo '<small>' . esc_html($detail) . '</small>';
        echo '</span><input type="checkbox" name="' . esc_attr($name) . '" value="1" ' .
            checked($value, true, false) . '><span class="nrg-switch" aria-hidden="true"></span></label>';
    }

    private static function number(string $name, string $label, int $value, int $min, int $max, string $help=''): void {
        echo '<label class="nrg-field"><span><strong>' . esc_html($label) . '</strong>';
        if ($help) echo '<small>' . esc_html($help) . '</small>';
        echo '</span><input type="number" name="' . esc_attr($name) . '" min="' . $min .
            '" max="' . $max . '" value="' . esc_attr((string)$value) . '"></label>';
    }

    private static function cache(): void {
        $s=Settings::get_all();
        $providers=CacheEnvironment::providers();
        $signals=CacheEnvironment::signals($providers);
        $ls=isset($providers['litespeed-cache/litespeed-cache.php']);
        $breeze=isset($providers['breeze/breeze.php']);
        self::card_open('Automatic cache optimisation','Use your installed cache. No second caching engine or full-content scan.');
        echo '<div class="nrg-system-list">';
        foreach ([
            'Cache plugin'=>CacheEnvironment::provider_name($providers),
            'Cache-first mode'=>!empty($s['cache_first'])?'On':'Off',
            'Varnish (server page cache)'=>$signals['varnish'],
            'Redis / object cache'=>$signals['object_cache'],
            'Page-cache evidence'=>$signals['dropin'],
        ] as $label=>$value) echo '<div><span>'.esc_html($label).'</span><strong>'.esc_html($value).'</strong></div>';
        echo '</div>';
        if (count($providers)>1) self::note('Multiple cache-capable plugins detected. Verify which one owns public HTML caching; do not enable competing page caches.','warning');
        if (!$providers) self::note('No known active page-cache plugin. Hosting/CDN caching may still be active. Cache-first mode does not install a new cache.','warning');
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="section" value="cache_first">';
        self::checkbox('cache_first','Automatic cache-first optimisation',!empty($s['cache_first']),'On by default. Avoid unused cache-purge queries; keep provider exclusions, publishing invalidation and rate protection.');
        self::action_form('nrg_save_core');echo '</form>';
        echo '<h3>Redis / object cache</h3><p>Uses your existing WordPress object-cache backend for query results and bounded protection counters. No separate Redis connection, database scan or global flush.</p>';
        if (Counter::available()) {
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ncg_cache_probe"><input type="hidden" name="return_to" value="cache">';
            wp_nonce_field('ncg_cache_probe'); submit_button('Check object cache','secondary'); echo '</form>';
        } else self::note('External object cache not active. Enable your hosting provider’s Redis integration if appropriate; origin counters remain fail-open.','warning');
        if ($breeze) {
            echo '<h3>Breeze / hosting cache</h3><div class="nrg-system-list">';
            foreach (['page_cache'=>'Breeze page cache','auto_purge'=>'Automatic Varnish invalidation','link_preload'=>'Link preloading'] as $key=>$label)
                echo '<div><span>'.esc_html($label).'</span><strong>'.esc_html($signals[$key]??'Unknown').'</strong></div>';
            echo '</div><p>Keep page caching enabled and correct publishing invalidation. Avoid aggressive link/archive preloading on large news sites. Cloudways must confirm request no-cache lookup behaviour at Varnish; this plugin cannot alter an upstream lookup from PHP.</p>';
            if (($signals['page_cache']??'')==='Off (configured)') self::note('Breeze page cache is configured OFF. Verify the existing cache owner before enabling it.','warning');
        }
        if (!$ls && !$breeze && $providers)
            echo '<p>The detected plugin owns its cache lookup, exclusions and purges. Newsroom Guard avoids unused purge work and does not rewrite unsupported settings.</p>';
        echo '<p class="nrg-footnote">Public cache HITs must be checked through response headers and origin logs. Never force private or logged-in pages into public cache.</p>';
        self::card_close();
        echo '<div class="nrg-columns">';
        self::card_open('Content Acceleration Engine', 'Opt-in private read models and separately approved public JSON delivery.');
        $snapshotReady = defined('NCG_SNAPSHOT_DIR') && SnapshotStorage::configured() !== null;
        echo '<p><strong>' . esc_html($snapshotReady ? 'Private storage configured' : 'Private storage unavailable; see CONTENT-ACCELERATION.md') . '</strong></p>';
        $metrics = SnapshotEngine::diagnostics();
        if ($metrics) echo '<p>' . esc_html((string)$metrics['records']) . ' occupied slots / ' . esc_html((string)$metrics['max_records']) . ' · ' . esc_html(size_format($metrics['bytes'])) . ' stored</p>';
        if ($metrics) {
            echo '<p>Regeneration: ' . esc_html($metrics['pending'] ? 'Pending/retrying' : 'Generation applied') . '</p>';
            echo '<p>Public JSON producer: ' . esc_html($metrics['public_configured'] ? 'Configured — HTTP route unverified' : 'Off') . '</p>';
            echo '<p>Cloudflare URL purge: ' . esc_html($metrics['edge_configured'] ? 'Configured — verify live zone' : 'Off') . '</p>';
            $edge=get_option('ncg_snapshot_edge_status',[]);
            if (is_array($edge) && isset($edge['ok'],$edge['at'])) {
                echo '<p>Last edge attempt: ' . esc_html($edge['ok'] ? 'API reported success' : 'Failed') . ' · ' .
                    esc_html(wp_date('Y-m-d H:i:s',(int)$edge['at'])) . '</p>';
            }
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="ncg_snapshot_settings">';
        wp_nonce_field('ncg_snapshot_settings');
        self::checkbox('enabled', 'Enable private snapshots', SnapshotEngine::enabled(), 'Explicit theme/CLI integration required. Live visibility is checked on reads.');
        submit_button('Save snapshot settings');
        if ($snapshotReady && SnapshotEngine::enabled()) {
            echo '<button type="submit" class="button" name="operation" value="warm">Warm latest articles</button> ';
            echo '<button type="submit" class="button" name="operation" value="purge">Clear and revoke snapshots</button> ';
            if (!empty($metrics['public_configured'])) echo '<button type="submit" class="button" name="operation" value="public_refresh">Refresh public bundle</button>';
        }
        echo '</form><p>Private reads require WordPress. The separately configured public handler bypasses WordPress and SQL, but needs server routing, approval policy and staging verification. No speedup is inferred.</p>';
        self::card_close();
        if ($ls) {
        self::card_open('LiteSpeed controls', 'Newsroom Guard’s URL purges and .htaccess cache rules are LiteSpeed-only. These settings do not change Breeze or Varnish.');
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="section" value="cache">';
        self::checkbox('query_collapse','Normalize tracking query keys',!!$s['query_collapse'],'Keep protected and content-changing keys in cache identity.');
        self::checkbox('ignore_request_no_cache','Reuse eligible cached responses even on client no-cache requests',!!$s['ignore_request_no_cache'],'Affects hard refresh for all clients; verify privacy and purges on staging.');
        self::checkbox('purge_home','Purge home page on article updates',!!$s['purge_home']);
        self::checkbox('purge_categories','Purge related categories',!!$s['purge_categories']);
        self::checkbox('purge_feeds','Purge feeds',!!$s['purge_feeds']);
        self::checkbox('purge_sitemap','Purge sitemaps',!!$s['purge_sitemap']);
        self::action_form('nrg_save_core');echo '</form>';self::card_close();
        }
        echo '</div>';
        echo '<details class="nrg-panel"><summary>Advanced resource and database tools</summary>';
        self::warm_profile();
        self::autoload_audit();
        self::autoload_policy();
        echo '</details>';
        if ($ls) self::note('Verify LiteSpeed cache rules and privacy exclusions on staging.', 'warning');
    }

    private static function warm_profile(): void {
        self::card_open('Resource efficiency — private snapshot worker','Cooperative limits apply only to optional warming, never publishing or protection.');
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ncg_snapshot_settings"><input type="hidden" name="operation" value="warm_profile">';
        wp_nonce_field('ncg_snapshot_settings');
        echo '<label>Worker profile <select name="warm_profile">';
        $current=ResourceBudget::profile();
        foreach (ResourceBudget::profiles() as $name=>$limits) {
            echo '<option value="'.esc_attr($name).'" '.selected($current,$name,false).'>'.esc_html(ucfirst($name).' — '.$limits[0].'s / '.$limits[1].' MiB / '.$limits[2].' items').'</option>';
        }
        echo '</select></label>'; submit_button('Save worker profile','secondary'); echo '</form>';
        echo '<p class="nrg-footnote">One warm worker per site storage; checkpoints resume through existing cron reconciliation. Soft limits between items, not hard PHP or host limits. Oversized records retain native fallback.</p>';
        self::card_close();
    }

    private static function autoload_policy(): void {
        self::card_open('Optional autoload optimisation','Only the plugin-owned historical metrics option is eligible. Core and third-party options are never modified.');
        if (!AutoloadPolicy::supported()) {
            self::note('WordPress 6.6+ autoload API required. Read-only audit remains available.');
        } else {
            if (($_SERVER['REQUEST_METHOD']??'')==='POST' && isset($_POST['nrg_autoload_policy'])) {
                $nonce=$_POST['nrg_autoload_policy_nonce']??'';
                if (!is_string($nonce)||!wp_verify_nonce(wp_unslash($nonce),'nrg_autoload_policy')) self::note('Invalid request.','warning');
                else {
                    $op=$_POST['nrg_autoload_policy'];
                    $ok=$op==='disable'?AutoloadPolicy::disable():($op==='restore'?AutoloadPolicy::restore():false);
                    self::note($ok?'Autoload operation verified.':'No verified change; inspect the audit.');
                }
            }
            echo '<form method="post" action="'.esc_url(self::url('cache')).'">';
            wp_nonce_field('nrg_autoload_policy','nrg_autoload_policy_nonce');
            echo '<button type="submit" class="button" name="nrg_autoload_policy" value="disable">Exclude historical metrics from autoload</button> ';
            echo '<button type="submit" class="button" name="nrg_autoload_policy" value="restore">Restore previous autoload eligibility</button></form>';
            echo '<p class="nrg-footnote">Explicit administrator action. No option values deleted. Rollback restores effective on/off eligibility, not the original automatic flag spelling.</p>';
        }
        self::card_close();
    }

    private static function autoload_audit(): void {
        self::card_open('Autoload Audit', 'Inspect the database footprint of autoloaded options for the current site.');
        echo '<form method="post" action="' . esc_url(self::url('cache') . '#nrg-autoload-audit') . '">';
        echo '<div id="nrg-autoload-audit">';
        wp_nonce_field('nrg_autoload_audit', 'nrg_autoload_nonce');
        submit_button('Run read-only audit', 'secondary', 'nrg_run_autoload_audit');
        echo '</div></form>';

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['nrg_run_autoload_audit'])) {
            $nonce = $_POST['nrg_autoload_nonce'] ?? '';
            if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), 'nrg_autoload_audit')) {
                self::note('Audit request expired or invalid. Run the audit again.', 'warning');
            } else {
                $report = CacheEnvironment::autoload_audit();
                if ($report === null) {
                    self::note('The database audit was unavailable. No options were changed.', 'warning');
                } else {
                    self::worker_rows([
                        'Total autoloaded value bytes' => number_format_i18n($report['bytes']),
                        'Autoloaded options' => number_format_i18n($report['count']),
                    ]);
                    if ($report['largest']) {
                        echo '<h3>Largest autoloaded options (up to 20)</h3>';
                        echo '<table class="widefat striped"><thead><tr><th scope="col">Option name</th><th scope="col">Value size (bytes)</th></tr></thead><tbody>';
                        foreach ($report['largest'] as $option) {
                            echo '<tr><th scope="row" style="overflow-wrap:anywhere">' . esc_html($option['option_name']) .
                                '</th><td>' . esc_html(number_format_i18n((int) $option['bytes'])) . '</td></tr>';
                        }
                        echo '</tbody></table>';
                    }
                }
            }
        }

        echo '<p class="nrg-footnote">Reads stored value sizes, not PHP memory use. Option values are never retrieved or displayed. No options, cache entries or schedules are changed.</p>';
        self::card_close();
    }

    private static function bots(): void {
        $s = Settings::get_all();
        self::card_open('Origin & bot protection', 'IP rate rules, scanner detection and conservative limits');
        if (defined('NCG_MU_SEARCH_GUARD_LOADED')) self::note('Strict early Search Guard MU is independently loaded from wp-content/mu-plugins and is NOT disabled by the bot switch.', 'warning');
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="section" value="bots">';
        self::checkbox('bot_module','Bot Protection module',Modules::on('bot'),'Disables ordinary plugin request protection when off. Independent MU Search Guard remains separate.');
        self::checkbox('enabled','Enable origin protection',!!$s['enabled']);
        self::checkbox('dry_run','Dry run before enforcement',!!$s['dry_run'],'Observe decisions before blocking visitors.');
        self::number('origin_threshold','Requests per origin window',(int)$s['origin_threshold'],1,10000);
        self::number('rest_limit','REST requests per configured window',(int)$s['rest_limit'],1,10000);
        self::number('limit_404','404 limit',(int)$s['limit_404'],1,10000);
        self::action_form('nrg_save_core');echo '</form>';
        echo '<a class="nrg-text-link" href="' . esc_url(admin_url('options-general.php?page=news-cache-guard')) . '">Advanced IP allowlist, CIDR policies and XML-RPC rules →</a>';
        self::card_close();
    }

    private static function workers(): void {
        $enabled = Modules::on('worker');
        $scheduler = class_exists('ActionScheduler', false) || function_exists('as_schedule_single_action');
        $rank = defined('RANK_MATH_VERSION') || class_exists('RankMath', false) || class_exists('\\RankMath\\Helper', false);
        $yoast = defined('WPSEO_VERSION') || class_exists('WPSEO_Options', false);
        $cron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
        $async_disabled = $enabled && WorkerGuard::disable_async_runner();

        self::card_open('Worker and cron readiness', 'Read-only snapshot. A scheduled timestamp is not evidence that the job ran.');
        if ($cron_disabled) {
            self::note('Page-triggered WP-Cron is off. Verify the external WP-Cron trigger on the server.', 'warning');
        }
        if (!$scheduler) {
            self::note('Action Scheduler was not detected on this site. This does not determine WP-Cron health.');
        }
        require_once __DIR__ . '/class-ncg-worker-diagnostics.php';
        $diagnostics = WorkerDiagnostics::snapshot();
        self::worker_rows([
            'WP-Cron trigger' => $diagnostics['wp_cron'],
            'Action Scheduler' => $scheduler ? 'Detected' : 'Not detected',
            'Action Scheduler async' => $diagnostics['async'],
            'Next WP-Cron queue event' => $diagnostics['next_queue'],
            'Next editorial cleanup event' => $diagnostics['next_cleanup'],
            'Oldest pending Action Scheduler job' => $diagnostics['oldest_pending'],
            'Queue indication' => $diagnostics['queue_signal'],
            'External server cron' => $diagnostics['server_cron'],
            'Operational check' => $diagnostics['risk'],
        ]);
        self::card_close();

        self::card_open('Worker protection', 'Configured caps apply only when Worker Guard and the relevant integration are active. They do not change PHP-FPM process counts.');
        self::worker_rows([
            'Action Scheduler actions per batch' => (string) WorkerGuard::batch_size(),
            'Action Scheduler concurrent batches' => (string) WorkerGuard::concurrent_batches(),
            'Yoast sitemap cap' => WorkerGuard::yoast_cap() . ' entries · ' . ($yoast ? 'Detected' : 'Not detected'),
            'Rank Math sitemap cap' => WorkerGuard::rank_math_cap() . ' links · ' . ($rank ? 'Detected' : 'Not detected'),
            'Rank Math sitemap cache policy' => WorkerGuard::rank_math_sitemap_cache(false)
                ? 'Force enabled (opt-in)' : 'Respect Rank Math and other filters',
        ]);
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        self::checkbox('worker','Enable Worker Guard',$enabled,
            'Turning this off removes Worker Guard filters. Existing cron configuration is unchanged.');
        echo '<input type="hidden" name="switch" value="worker">';
        self::action_form('nrg_save_modules','Save Worker Guard setting');
        echo '</form>';
        self::card_close();

        self::card_open('Advanced setup', 'Server-side checks and optional overrides. No commands are run from this dashboard.');
        echo '<details><summary>Show cron and wp-config.php instructions</summary>';
        echo '<p>Check your server scheduler logs for a successful WP-Cron run. A dedicated Action Scheduler runner does not run ordinary WP-Cron events such as scheduled posts or editorial cleanup.</p>';
        if ($scheduler) {
            $cli = 'wp --path=' . escapeshellarg(ABSPATH) . ' action-scheduler run --batch-size=' . WorkerGuard::batch_size() . ' --batches=1';
            echo '<p>After confirming the correct WordPress site, use this SSH command to test one batch. It executes due actions; it is not a dry run.</p>';
            self::worker_code($cli);
            if ($async_disabled) {
                echo '<p>Async loopbacks are already disabled by Worker Guard. Verify the replacement runner executes successfully on its schedule.</p>';
            } else {
                echo '<p>Do not disable async loopbacks until a replacement runner has been verified on its schedule. With Worker Guard enabled, the opt-in override is:</p>';
                self::worker_code("define( 'PMWG_DISABLE_ASYNC_RUNNER', true );");
            }
        }
        echo '<p>Optional wp-config.php overrides (examples):</p>';
        self::worker_code("define( 'PMWG_ACTION_SCHEDULER_BATCH_SIZE', 5 );\n"
            . "define( 'PMWG_ACTION_SCHEDULER_CONCURRENT_BATCHES', 1 );\n"
            . "define( 'PMWG_RANKMATH_LINKS_PER_SITEMAP', 200 );\n"
            . "define( 'PMWG_YOAST_LINKS_PER_SITEMAP', 250 );");
        echo '<p>If you change sitemap caps, clear the active SEO plugin’s sitemap cache as applicable and verify its sitemap index.</p></details>';
        self::card_close();
    }

    private static function worker_rows(array $rows): void {
        echo '<div class="nrg-system-list">';
        foreach ($rows as $label => $value) {
            echo '<div><span>' . esc_html($label) . '</span><strong>' . esc_html($value) . '</strong></div>';
        }
        echo '</div>';
    }

    private static function worker_code(string $code): void {
        echo '<pre style="white-space:pre-wrap;overflow-wrap:anywhere"><code>' . esc_html($code) . '</code></pre>';
    }

    private static function approvals(): void {
        self::card_open('Independent editorial review', 'Contributor and Author submissions require an independent Editor; Editor submissions require a different Editor');
        if (!Editorial::on('approvals')) self::note('Approvals are disabled. Enable the editorial master and Approvals group in Module Manager.', 'warning');
        else {
            $review_id=absint($_GET['review_id'] ?? 0);
            if ($review_id) EditorialAdmin::review_detail($review_id);
            else EditorialAdmin::queue();
        }
        self::card_close();
    }

    private static function audit(bool $alerts): void {
        self::card_open($alerts ? 'Security event feed' : 'Publishing accountability',
            'Server-side pagination, UTC dates, permitted filters and controlled access');
        if (!self::tables_ready()) {self::note('Editorial database tables are not installed or accessible.', 'warning'); self::card_close();return;}
        if (!Editorial::on('audit')) self::note('Audit collection is OFF. Older records, if any, remain available to Administrators.', 'warning');
        $filters = self::filters();
        echo '<form method="get" class="nrg-filters"><input type="hidden" name="page" value="' . self::SLUG .
            '"><input type="hidden" name="tab" value="' . ($alerts?'security':'audit') . '">';
        echo '<label>From (UTC)<input type="date" name="after" value="' . esc_attr($filters['after']) . '"></label>';
        echo '<label>To (UTC)<input type="date" name="before" value="' . esc_attr($filters['before']) . '"></label>';
        echo '<label>Actor ID<input type="number" min="0" name="actor" value="' . esc_attr((string)$filters['actor']) . '"></label>';
        echo '<label>Action<input type="text" name="event" maxlength="60" value="' . esc_attr($filters['event']) . '" placeholder="e.g. post_edited"></label>';
        echo '<button class="button nrg-filter-btn">Apply filters</button></form>';
        $rows=self::events($filters,$alerts,self::LIMIT+1, max(0,($filters['page']-1)*self::LIMIT));
        $more=count($rows)>self::LIMIT;
        echo '<div class="nrg-table-wrap"><table class="widefat nrg-table"><thead><tr><th>When (UTC)</th><th>Activity</th><th>Article</th><th>Actor</th><th>Source</th><th>IP</th><th>Priority</th></tr></thead><tbody>';
        if (!$rows) echo '<tr><td colspan="7"><div class="nrg-empty">No events match the selected filters.</div></td></tr>';
        foreach(array_slice($rows,0,self::LIMIT) as $r) {
            echo '<tr><td>' . esc_html($r->created_utc) . '</td><td><strong>' . esc_html($r->action) .
                '</strong><details><summary>Evidence</summary><pre>' . esc_html((string)$r->details) . '</pre></details></td><td>' .
                (int)$r->post_id . '</td><td>' . (int)$r->actor_id . '</td><td>' . esc_html($r->source) .
                '</td><td>' . esc_html($r->ip) . '</td><td>';
            self::chip($r->severity, $r->severity==='warning'||$r->severity==='critical'?'danger':'soft');
            echo '</td></tr>';
        }
        echo '</tbody></table></div><div class="nrg-pagination">';
        if ($filters['page']>1) echo '<a class="button" href="' . esc_url(add_query_arg('paged',$filters['page']-1)) . '">Previous</a>';
        echo '<span>Page ' . $filters['page'] . '</span>';
        if ($more) echo '<a class="button" href="' . esc_url(add_query_arg('paged',$filters['page']+1)) . '">Next</a>';
        echo '</div>';self::card_close();
    }

    private static function valid_date($value): string {
        $value = is_string($value) ? $value : '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)) return '';
        $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,new \DateTimeZone('UTC'));
        return $d && $d->format('Y-m-d')===$value ? $value : '';
    }

    public static function filters(): array {
        $source=($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? $_POST : $_GET;
        return [
            'after'=>self::valid_date(sanitize_text_field(wp_unslash($source['after']??''))),
            'before'=>self::valid_date(sanitize_text_field(wp_unslash($source['before']??''))),
            'actor'=>absint($source['actor']??0),
            'event'=>substr(sanitize_key(wp_unslash($source['event']??'')),0,60),
            'page'=>max(1,absint($source['paged']??1)),
        ];
    }

    private static function query_events(array $f,bool $alerts,int $limit,int $offset,int $before_id=0): array {
        $where=['1=1'];$args=[];
        if ($alerts) $where[]="severity IN ('warning','critical')";
        if ($f['after']){$where[]='created_utc >= %s';$args[]=$f['after'].' 00:00:00';}
        if ($f['before']){$where[]='created_utc < %s';$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$f['before'],new \DateTimeZone('UTC'));$args[]=$date->modify('+1 day')->format('Y-m-d 00:00:00');}
        if ($f['actor']){$where[]='actor_id = %d';$args[]=$f['actor'];}
        if ($f['event']){$where[]='action = %s';$args[]=$f['event'];}
        if ($before_id>0) {$where[]='id < %d';$args[]=$before_id;}
        $args[]=min(5001,max(1,$limit));$args[]=max(0,$offset);
        $sql=' WHERE '.implode(' AND ',$where).' ORDER BY id DESC LIMIT %d OFFSET %d';
        return [$sql,$args];
    }

    private static function events(array $filters,bool $alerts,int $limit,int $offset,int $before_id=0): array {
        global $wpdb;
        $table=Editorial::table('events');
        [$where,$args]=self::query_events($filters,$alerts,$limit,$offset,$before_id);
        return (array)$wpdb->get_results($wpdb->prepare("SELECT * FROM $table".$where,...$args));
    }

    private static function lock(): void {
        $e=Editorial::settings();
        self::card_open('Post-publication rules','The original published timestamp determines the deadline');
        if (empty($e['master'])) self::note('Editorial master is OFF. Post Lock will not enforce until it is enabled.', 'warning');
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        self::checkbox('lock','Enable Post Lock',!empty($e['lock']), 'Enforcement also requires Editorial Master ON.');
        self::number('lock_hours','Lock after (hours)',(int)$e['lock_hours'],0,720,'Default: 4 hours. 0 means immediately.');
        echo '<label class="nrg-field"><span><strong>Exempt user IDs</strong><small>Comma-separated IDs. Default 529. Never bypasses independent approval.</small></span><input type="text" name="bypass_ids" value="' .
            esc_attr((string)$e['bypass_ids']) . '"></label>';
        self::action_form('nrg_save_lock');echo '</form>';self::card_close();
    }

    private static function reports(): void {
        if (!Modules::on('reports')) {self::note('Reports module is OFF. Enable it from Module Manager. Existing audit evidence is preserved.','warning');return;}
        if (isset($_GET['summary']) && $_GET['summary']==='1') self::report_summary();
        else echo '<p><a class="nrg-small-btn" href="'.esc_url(self::url('reports',['summary'=>'1'])).'">Load 30-day activity summary</a> (optional database report)</p>';
        self::card_open('Export editorial evidence','Maximum 5,000 latest matching events per export; UTC timestamps; administrator-only');
        if (!self::tables_ready()) self::note('No editorial audit table is available.', 'warning');
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="nrg-export-form">';
        $f=self::filters();
        echo '<label>From (UTC)<input type="date" name="after" value="' . esc_attr($f['after']) . '"></label>';
        echo '<label>To (UTC)<input type="date" name="before" value="' . esc_attr($f['before']) . '"></label>';
        echo '<label>Actor user ID<input type="number" min="0" name="actor" value="' . esc_attr((string)$f['actor']) . '"></label>';
        echo '<label>Action<input type="text" name="event" maxlength="60" placeholder="Optional event name"></label>';
        echo '<label class="nrg-export-check"><input type="checkbox" name="alerts_only" value="1"> Security events only</label>';
        self::action_form('nrg_export_events','Export CSV');
        echo '</form><p class="nrg-footnote">CSV protects spreadsheet formula cells. Export access is restricted to administrators; handle IP addresses and editorial data under your retention policy.</p>';
        self::card_close();
    }

    private static function report_summary(): void {
        if (!self::tables_ready()) return;
        global $wpdb;
        $events=Editorial::table('events');
        $reviews=Editorial::table('reviews');
        $from=gmdate('Y-m-d H:i:s', time()-30*DAY_IN_SECONDS);
        $total=(int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $events WHERE created_utc >= %s", $from));
        $security=(int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $events WHERE severity IN ('warning','critical') AND created_utc >= %s", $from));
        $pending=(int)$wpdb->get_var("SELECT COUNT(*) FROM $reviews WHERE status='pending'");
        echo '<div class="nrg-stats">';
        self::stat('Audit events',number_format_i18n($total),'Last 30 days UTC');
        self::stat('Security events',number_format_i18n($security),'Last 30 days UTC','nrg-stat-accent');
        self::stat('Pending reviews',number_format_i18n($pending),'Current review queue');
        self::stat('Reporting coverage',Editorial::on('audit')?'Active':'Paused','Audit collection status');
        echo '</div>';
        self::card_open('Most frequent actions','Actual recorded events from the last 30 days UTC');
        $top=(array)$wpdb->get_results($wpdb->prepare(
            "SELECT action, COUNT(*) AS total FROM $events WHERE created_utc >= %s GROUP BY action ORDER BY total DESC LIMIT 6", $from));
        if (!$top) {echo '<div class="nrg-empty">No recorded activity in this reporting window.</div>';}
        else {
            echo '<div class="nrg-system-list">';
            foreach ($top as $r) echo '<div><span>' . esc_html($r->action) . '</span><strong>' .
                esc_html(number_format_i18n((int)$r->total)) . '</strong></div>';
            echo '</div>';
        }
        self::card_close();
    }


    /**
     * The settings below used to exist only on the old options-general page.
     * Keep every advanced origin/cache field inside Newsroom Guard, rather than
     * leaving hidden controls or a second full dashboard behind.
     */
    private static function advanced_select(string $key, string $label, string $selected, array $choices, string $help=''): void {
        echo '<label class="nrg-field"><span><strong>' . esc_html($label) . '</strong>';
        if ($help !== '') echo '<small>' . esc_html($help) . '</small>';
        echo '</span><select name="' . esc_attr($key) . '" class="nrg-advanced-select">';
        foreach ($choices as $value=>$name) {
            echo '<option value="' . esc_attr((string)$value) . '" ' .
                selected($selected, (string)$value, false) . '>' . esc_html($name) . '</option>';
        }
        echo '</select></label>';
    }

    private static function advanced_lines(string $key, string $label, string $value, string $help=''): void {
        echo '<label class="nrg-field nrg-advanced-lines"><span><strong>' . esc_html($label) . '</strong>';
        if ($help !== '') echo '<small>' . esc_html($help) . '</small>';
        echo '</span><textarea name="' . esc_attr($key) .
            '" rows="5" spellcheck="false" class="nrg-advanced-textarea">' .
            esc_textarea($value) . '</textarea></label>';
    }

    private static function advanced(): void {
        $s = Settings::get_all();
        echo '<p><a class="nrg-text-link" href="' . esc_url(self::url('settings')) . '">← Back to Module Manager</a></p>';
        self::note('All advanced cache, origin, proxy, scanner and XML-RPC settings are now part of this dashboard. Values are preserved when saving unrelated modules.');
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="nrg-advanced-form">';

        self::card_open('Origin protection policies','Thresholds and timing for requests reaching WordPress PHP');
        self::checkbox('emergency_mode', 'Emergency origin protection', !empty($s['emergency_mode']),
            'Halve the origin threshold while this mode is on.');
        self::advanced_select('default_policy','Default protection policy',(string)$s['default_policy'],
            ['monitor'=>'Monitor only','safe_shared'=>'Safe shared cache','cache_only'=>'Cache-only / limit PHP-origin requests']);
        foreach ([
            ['origin_window','Origin window (seconds)',5,3600],
            ['protection_duration','Protection duration (seconds)',10,86400],
            ['miss_limit','Protected cache-MISS allowance',1,10000],
            ['miss_window','MISS window (seconds)',5,3600],
            ['unique_url_limit','Unique uncached URL allowance',1,10000],
            ['unique_url_window','Unique URL window (seconds)',5,3600],
            ['window_404','404 tracking window (seconds)',5,3600],
            ['rest_window','REST tracking window (seconds)',5,3600],
            ['retry_after','Retry-After header (seconds)',1,3600]
        ] as $row) {
            self::number($row[0],$row[1],(int)$s[$row[0]],$row[2],$row[3]);
        }
        self::advanced_select('excess_action','Origin excess response',(string)$s['excess_action'],
            ['429'=>'429 · Too Many Requests','403'=>'403 · Forbidden']);
        self::card_close();

        self::card_open('Trusted client identity & IP policy','Configuration is security-sensitive; review CIDRs before applying');
        self::checkbox('trust_cloudflare','Trust CF-Connecting-IP for verified proxies only',
            !empty($s['trust_cloudflare']),
            'Never trust client-supplied headers from an unverified proxy.');
        self::number('ipv4_prefix','IPv4 identity bucket',(int)$s['ipv4_prefix'],8,32);
        self::number('ipv6_prefix','IPv6 identity bucket',(int)$s['ipv6_prefix'],32,128);
        self::advanced_lines('trusted_proxy_cidrs','Trusted proxy CIDRs',
            (string)$s['trusted_proxy_cidrs'],'One CIDR per line. Match only proxies you operate or verify.');
        self::advanced_lines('allowlist','Rate-limit allowlist',(string)$s['allowlist'],
            'One IP or CIDR per line. Does not override WordPress content privacy.');
        self::advanced_lines('denylist','Rate-limit denylist',(string)$s['denylist'],
            'One IP or CIDR per line.');
        self::advanced_lines('rules','CIDR policy overrides',(string)$s['rules'],
            'CIDR|policy|threshold|window|duration|miss|unique|404');
        self::card_close();

        self::card_open('Cache-key & request diagnostics','Native LiteSpeed policies remain authoritative');
        self::advanced_lines('drop_query_keys','Ignored query-key patterns',(string)$s['drop_query_keys'],
            'Tracking keys only. Never drop values that affect content or access.');
        self::advanced_lines('protected_query_keys','Protected query keys',(string)$s['protected_query_keys'],
            'Keys that may affect content identity must not be dropped from the cache key.');
        self::advanced_lines('scanner_paths','Scanner paths',(string)$s['scanner_paths'],
            'One safe-reject path per line.');
        self::advanced_select('scanner_action','Scanner response',(string)$s['scanner_action'],
            ['404'=>'404 · Not Found','403'=>'403 · Forbidden']);
        self::advanced_select('xmlrpc_mode','XML-RPC policy',(string)$s['xmlrpc_mode'],
            ['disable'=>'Disable','rate_limit'=>'Rate-limit','allow'=>'Allow']);
        self::number('xmlrpc_limit','XML-RPC rate limit',(int)$s['xmlrpc_limit'],1,10000);
        self::checkbox('debug_headers','Emit X-NCG-* diagnostic headers',!empty($s['debug_headers']),
            'Disable after testing to reduce information exposure.');
        self::action_form('nrg_save_advanced','Save advanced controls');
        self::card_close();
        echo '</form>';

        self::card_open('Diagnostics and generated LiteSpeed rules',
            'These tools run only when explicitly invoked by an Administrator');
        echo '<div class="nrg-advanced-tools">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="ncg_sync_htaccess">';
        wp_nonce_field('ncg_sync_htaccess');
        echo '<button class="button">Synchronize .htaccess</button></form>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="ncg_cache_probe">';
        wp_nonce_field('ncg_cache_probe');
        echo '<button class="button">Check object-cache atomic operations</button></form>';
        echo '</div>';
        echo '<p class="nrg-footnote">The existing News Cache Guard marker is retained for safe .htaccess upgrades. The early MU Search Guard remains separately installed.</p>';
        $lines = Htaccess::rules();
        echo '<pre class="nrg-advanced-preview">' . esc_html($lines ?
            implode("\n", $lines) : 'No plugin-managed LiteSpeed rules are currently generated.') . '</pre>';
        self::card_close();
    }

    public static function save_advanced(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden', 403);
        check_admin_referer('nrg_save_advanced');
        // Start with every existing value and modify ONLY fields shown in this form.
        // Never reset LiteSpeed purge settings, bot enablement or CIDR policy
        // when an unrelated module toggle is saved.
        $values = Settings::get_all();
        foreach (['emergency_mode','trust_cloudflare','debug_headers'] as $key) {
            $values[$key] = empty($_POST[$key]) ? 0 : 1;
        }
        foreach ([
            'origin_window','protection_duration','miss_limit','miss_window',
            'unique_url_limit','unique_url_window','window_404','rest_window',
            'retry_after','ipv4_prefix','ipv6_prefix','xmlrpc_limit'
        ] as $key) {
            if (isset($_POST[$key]) && is_scalar($_POST[$key])) {
                $values[$key] = (int)$_POST[$key];
            }
        }
        foreach ([
            'default_policy','excess_action','scanner_action','xmlrpc_mode',
            'trusted_proxy_cidrs','allowlist','denylist','rules',
            'drop_query_keys','protected_query_keys','scanner_paths'
        ] as $key) {
            if (isset($_POST[$key]) && is_string($_POST[$key])) {
                $values[$key] = wp_unslash($_POST[$key]);
            }
        }
        update_option(Settings::OPTION, Settings::sanitize($values), false);
        $sync = Htaccess::sync();
        self::redirect('settings', empty($sync['ok']) ? 'htaccess_failed' : 'saved',
            ['panel'=>'advanced']);
    }

    /**
     * Release settings deliberately live inside Module Manager so the plugin
     * retains one WordPress admin interface and familiar Plugins -> Update.
     */
    private static function github_updates(): void {
        $channel = GitHubUpdates::channel();
        $status = GitHubUpdates::release_status($channel);
        $release = $status['release'];
        $editable = current_user_can('update_plugins') &&
            (!is_multisite() || current_user_can('manage_network_plugins'));

        echo '<p><a class="nrg-text-link" href="' . esc_url(self::url('settings')) .
            '">← Back to Module Manager</a></p>';
        self::card_open('GitHub Releases', 'Official source: indigiti/wpncgx · WordPress-native update system');
        echo '<div class="nrg-system-list">';
        echo '<div><span>Installed WordPress plugin</span><strong>Newsroom Guard ' . esc_html(NCG_VERSION) . '</strong></div>';
        echo '<div><span>Source repository</span><strong><a href="' . esc_url(GitHubUpdates::UPDATE_URI) .
            '" target="_blank" rel="noopener noreferrer">indigiti/wpncgx</a></strong></div>';
        echo '<div><span>Release channel</span><strong>' .
            esc_html($channel === 'testing' ? 'Testing (includes prereleases)' : 'Stable only') . '</strong></div>';

        if ($status['status'] === 'ok' && is_array($release)) {
            $has_update = version_compare($release['version'], NCG_VERSION, '>');
            echo '<div><span>Latest eligible release</span><strong>' . esc_html($release['version']) . '</strong></div>';
            echo '<div><span>Update status</span><strong>';
            self::chip($has_update ? 'Newer release available' : 'No newer release',
                $has_update ? 'danger' : 'soft');
            echo '</strong></div>';
            echo '<div><span>Release notes</span><strong><a href="' . esc_url($release['url']) .
                '" target="_blank" rel="noopener noreferrer">View verified GitHub release</a></strong></div>';
        } else {
            echo '<div><span>Latest eligible release</span><strong>' .
                esc_html($status['status'] === 'empty' ? 'None in selected channel' : 'Unavailable') .
                '</strong></div>';
            self::note((string)$status['message'], $status['status'] === 'error' ? 'warning' : 'neutral');
        }
        if (!empty($status['checked'])) {
            echo '<div><span>Last GitHub API check</span><strong>' .
                esc_html(gmdate('Y-m-d H:i', (int)$status['checked'])) . ' UTC</strong></div>';
        }
        echo '</div>';
        self::card_close();

        self::card_open('Release channel', 'Stable is recommended for production news publishing sites');
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="nrg_github_save">';
        wp_nonce_field('nrg_github_save');
        echo '<fieldset class="nrg-update-choices"><legend class="screen-reader-text">GitHub release channel</legend>';
        echo '<label><input type="radio" name="channel" value="stable" ' .
            checked($channel, 'stable', false) . ($editable ? '' : ' disabled') .
            '><span><strong>Stable</strong><small>Official final releases only. Never install release candidates automatically.</small></span></label>';
        echo '<label><input type="radio" name="channel" value="testing" ' .
            checked($channel, 'testing', false) . ($editable ? '' : ' disabled') .
            '><span><strong>Testing</strong><small>Includes GitHub prereleases (such as v1.2.0-rc4). Use on staging first.</small></span></label>';
        echo '</fieldset>';
        echo '<div class="nrg-form-footer"><button type="submit" class="button button-primary nrg-primary"' .
            ($editable ? '' : ' disabled') . '>Save release channel</button></div>';
        echo '</form>';
        self::card_close();

        self::card_open('Update and installation controls', 'WordPress manages file replacement, plugin permissions and rollback');
        echo '<p>After a new eligible GitHub release is published, WordPress will display an available update for Newsroom Guard under Plugins. Updates require the built-in <code>update_plugins</code> capability.</p>';
        echo '<p>The first version containing the GitHub updater must be installed once using DigiOps or a manual ZIP. Future releases use the WordPress update mechanism.</p>';
        echo '<p>Automatic installation is not switched on by this module. Manage the native WordPress per-plugin auto-update setting on the Plugins page if you explicitly want unattended updates. Avoid prerelease auto-updates on a production newsroom.</p>';
        echo '<div class="nrg-advanced-tools">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="nrg_github_check">';
        wp_nonce_field('nrg_github_check');
        echo '<button type="submit" class="button"' . ($editable ? '' : ' disabled') .
            '>Check GitHub releases now</button></form>';
        echo '<a class="button" href="' . esc_url(admin_url('plugins.php')) .
            '">Open WordPress Plugins</a>';
        echo '</div>';
        echo '<p class="nrg-footnote">Only exact release ZIPs published from the official GitHub repository are accepted; WordPress verifies their SHA-256 checksum before installing. Failed verification blocks the update rather than replacing site files.</p>';
        if (!$editable) self::note('Only a WordPress administrator with plugin-update permissions can change the release channel or force a check.', 'warning');
        self::card_close();
    }

    private static function legacy_media_rules(): void {
        self::card_open('Broken external image URLs','Generate a temporary redirect for one approved media host. No database scan or automatic server change.');
        $configured=(string)Settings::get('legacy_media_host','');
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="nrg_save_legacy_media">';
        wp_nonce_field('nrg_save_legacy_media');
        echo '<label>Approved image hostname <input type="text" name="host" maxlength="253" value="'.esc_attr($configured).'" placeholder="media.example.com"></label>';
        echo '<p>Leave blank to disable. Corrects only matching malformed attachment URLs and responsive image URLs as they are used. No historical content or attachment metadata is rewritten.</p>';
        echo '<label><input type="checkbox" name="verified" value="1"> I verified that corrected HTTPS image URLs work on this host.</label>';
        submit_button('Save media correction','secondary');
        echo '</form><hr>';
        echo '<form method="post"><label>Hostname for redirect rule preview <input type="text" name="ncg_media_host" maxlength="253" value="'.esc_attr($configured).'" placeholder="media.example.com"></label>';
        wp_nonce_field('ncg_media_rules','ncg_media_nonce');
        submit_button('Generate redirect rule','secondary');
        echo '</form>';
        if (($_SERVER['REQUEST_METHOD']??'')==='POST' && isset($_POST['ncg_media_host'])) {
            $nonce=$_POST['ncg_media_nonce']??'';
            $host=$_POST['ncg_media_host'];
            if (!is_string($nonce)||!wp_verify_nonce(wp_unslash($nonce),'ncg_media_rules')||!is_string($host)) {
                self::note('Invalid request.','warning');
            } else {
                $rule=LegacyMedia::apache_rule(wp_unslash($host));
                if ($rule==='') self::note('Enter an exact public DNS hostname, without a scheme or path.','warning');
                else {
                    echo '<p>Verify that corrected HTTPS objects return actual images, then test this rule before the WordPress rewrite block on staging. Ask your hosting provider to apply the equivalent at Nginx or CDN level when possible.</p><pre style="white-space:pre-wrap">'.esc_html($rule).'</pre>';
                    echo '<p>Only the observed uploads/https path, full directory and UUID image filenames match. No arbitrary redirect or remote fetch. Use 302 during verification.</p>';
                }
            }
        }
        self::card_close();
    }

    public static function save_legacy_media(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden',403);
        check_admin_referer('nrg_save_legacy_media');
        $raw=$_POST['host']??null;
        if (!is_string($raw)) self::redirect('media','legacy_media_invalid');
        $host=strtolower(trim(wp_unslash($raw)));
        if ($host!=='' && (!LegacyMedia::valid_host($host) || empty($_POST['verified'])))
            self::redirect('media','legacy_media_invalid');
        $values=Settings::get_all();
        $values['legacy_media_host']=$host;
        update_option(Settings::OPTION,Settings::sanitize($values),false);
        self::redirect('media','legacy_media_saved');
    }

    private static function media_policy(): void {
        $config=MediaPolicy::settings();
        echo '<p><a class="nrg-text-link" href="' . esc_url(self::url('settings')) .
            '">← Back to Module Manager</a></p>';
        self::card_open('Allowed file types', 'Select the permitted formats before enabling the upload restriction');
        self::note('If enabled, this applies to all new WordPress uploads and sideloads, including administrator uploads and automated e-paper imports. Older attachments are unaffected.', 'warning');
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="nrg_save_media_policy">';
        wp_nonce_field('nrg_save_media_policy');
        echo '<fieldset class="nrg-media-types"><legend>Permitted formats</legend>';
        foreach (MediaPolicy::supported_types() as $key=>$row) {
            echo '<label><input type="checkbox" name="media_types[]" value="' . esc_attr($key) . '" ' .
                checked(in_array($key,$config['types'],true),true,false) . '><span>' .
                esc_html($row['label']) . '</span></label>';
        }
        echo '</fieldset>';
        self::number('max_kb','Maximum file size (KB)',(int)$config['max_kb'],
            MediaPolicy::MIN_KB,MediaPolicy::MAX_KB,'1 KB = 1,024 bytes. Default 500 KB; maximum configurable 20 MB. Server upload limits may be lower.');
        echo '<p class="nrg-footnote">Effective configuration: ' . esc_html(MediaPolicy::error_message()) . '</p>';
        echo '<p class="nrg-footnote"><strong>Compatibility:</strong> MediaFlow is a separate plugin and can resize images after upload. Allowing a larger source image can improve its results. Enable PDF explicitly if this WordPress installation publishes e-paper PDFs.</p>';
        echo '<p class="nrg-footnote">Disallowed SVG, HTML, scripts, and executable files cannot be enabled. File extensions are checked against actual file content; changing settings never processes historical uploads.</p>';
        self::action_form('nrg_save_media_policy','Save upload policy');
        echo '</form>';self::card_close();
        self::card_open('Activation status','Configuration is independent from the upload enforcement switch');
        echo '<p>Upload enforcement is currently <strong>' . (Modules::on('media_uploads') ? 'ON' : 'OFF') .
            '</strong>. Return to Module Manager to change enforcement; saving formats or the size limit does not turn the policy on automatically.</p>';
        echo '<a class="nrg-text-link" href="' . esc_url(self::url('settings')) .
            '">Manage upload enforcement →</a>';
        self::card_close();
    }

    public static function save_media_policy(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden',403);
        check_admin_referer('nrg_save_media_policy');
        $max=isset($_POST['max_kb']) && is_scalar($_POST['max_kb'])
            ? (string)wp_unslash($_POST['max_kb']) : '';
        $raw=$_POST['media_types']??[];
        if (!preg_match('/^[0-9]{1,5}$/D',$max) || (int)$max<MediaPolicy::MIN_KB ||
            (int)$max>MediaPolicy::MAX_KB || !is_array($raw)) {
            self::redirect('settings','media_invalid',['panel'=>'media']);
        }
        $allowed=array_keys(MediaPolicy::supported_types());
        $types=[];
        foreach ($raw as $key) {
            if (is_string($key) && in_array($key,$allowed,true) && !in_array($key,$types,true)) {
                $types[]=$key;
            }
        }
        if (!$types) self::redirect('settings','media_invalid',['panel'=>'media']);
        update_option(MediaPolicy::OPTION,MediaPolicy::clean([
            'max_kb'=>(int)$max,
            'types'=>$types,
        ]),false);
        self::redirect('media','media_saved');
    }

    private static function settings(): void {
        if (isset($_GET['panel']) && sanitize_key(wp_unslash($_GET['panel'])) === 'advanced') {
            self::advanced();
            return;
        }
        if (isset($_GET['panel']) && sanitize_key(wp_unslash($_GET['panel'])) === 'updates') {
            self::github_updates();
            return;
        }
        if (isset($_GET['panel']) && sanitize_key(wp_unslash($_GET['panel'])) === 'media') {
            self::media_policy(); self::legacy_media_rules();
            return;
        }
        $e=Editorial::settings();
        echo '<div class="nrg-columns">';
        self::card_open('Module Manager','Changes are saved server-side; each supported module executes only when enabled');
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="switch" value="all">';
        echo '<h3>Protection and performance</h3>';
        self::checkbox('bot','Bot Protection',Modules::on('bot'),'Ordinary WordPress request limits; independently installed MU Search Guard is not affected.');
        self::checkbox('worker','Worker Guard',Modules::on('worker'),'Action Scheduler and sitemap caps; default ON for existing installs.');
        self::checkbox('reports','Reports and CSV exports',Modules::on('reports'),'Administrator-only reporting, no public-page cost.');
        echo '<div class="nrg-divider"></div><h3>Media and content policies</h3>';
        $media = MediaPolicy::settings();
        self::checkbox('media_uploads','Restrict uploaded file types and size',Modules::on('media_uploads'),
            'Uses the configured allowlist and maximum size for WordPress uploads and sideloads. OFF by default; does not modify existing media.');
        echo '<p class="nrg-footnote">Current upload policy: ' . esc_html(MediaPolicy::error_message()) . '</p>';
        echo '<a class="nrg-text-link" href="' . esc_url(self::url('media')) . '">Configure file types & maximum size →</a>';
        self::checkbox('category_creation','Administrators alone can create categories',Modules::on('category_creation'),
            'Prevents new WordPress categories through standard APIs without removing Editor role capabilities. Existing categories can still be assigned.');
        self::checkbox('post_history','Track Post History and Editorial Activity',Modules::on('post_history'),
            'Independent staff attribution for articles; does not enable editorial approvals or locking, and does not change public bylines.');
        self::checkbox('featured_alt','Auto-fill empty featured-image alt text',Modules::on('featured_alt'),
            'Uses the article title only when the shared image attachment has no alt text and the editor can edit the attachment. Existing alt text is never overwritten.');
        echo '<div class="nrg-divider"></div><h3>Editorial</h3>';
        self::checkbox('master','Editorial master',!empty($e['master']),'OFF by default. Enables the selected editorial rules below.');
        self::checkbox('audit','Publishing Audit',!empty($e['audit']),'Records publication changes in dedicated tables.');
        self::checkbox('security','Security Intelligence',!empty($e['security']),'Requires Editorial Master and Publishing Audit to record alerts.');
        self::checkbox('approvals','Two-person Editorial Approvals',!empty($e['approvals']),'Independent review, including Editors approving other Editors.');
        self::checkbox('lock','Post-Publication Lock',!empty($e['lock']),'Time-based restrictions with explicit exemptions.');
        echo '<label class="nrg-confirm"><input type="checkbox" name="confirm_enforcement" value="1"><span>I have validated editorial enforcement on staging and understand that enabling it changes publishing permissions.</span></label>';
        self::action_form('nrg_save_modules','Save module configuration');
        echo '</form>';self::card_close();
        self::card_open('Configuration status', 'Current configuration');
        self::system_rows();
        echo '<div class="nrg-divider"></div><h3>Cache & Performance</h3><p>LiteSpeed keeps its own cache controls. Change this plugin’s query and purge controls in the Cache tab.</p>';
        echo '<a class="nrg-text-link" href="' . esc_url(self::url('cache')) . '">Open cache controls →</a>';
        echo '<div class="nrg-divider"></div><h3>GitHub Release Updates</h3><p>Choose Stable or Testing releases; inspect the latest version and check for updates using native WordPress plugin updates.</p>';
        echo '<a class="nrg-text-link" href="' . esc_url(self::url('settings',['panel'=>'updates'])) . '">Manage GitHub updates →</a>';

        echo '<div class="nrg-divider"></div><h3>Advanced origin rules</h3>';
        echo '<p>Existing CIDR rules, proxy trust, XML-RPC and diagnostic tools are preserved.</p>';
        echo '<a class="nrg-text-link" href="' . esc_url(self::url('settings', ['panel'=>'advanced'])) . '">Open advanced controls →</a>';
        self::card_close();echo '</div>';
    }

    private static function redirect(string $tab,string $notice,array $extra = []): void {
        wp_safe_redirect(self::url($tab, array_merge(['nrg_notice'=>$notice], $extra)));
        exit;
    }

    public static function save_modules(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden',403);
        check_admin_referer('nrg_save_modules');
        $scope=sanitize_key(wp_unslash($_POST['switch']??'all'));
        $m=Modules::all();$e=Editorial::settings();
        $keys=$scope==='worker' ? ['worker'] : ['bot','worker','reports','media_uploads','category_creation','featured_alt','post_history'];
        foreach ($keys as $key) $m[$key]=!empty($_POST[$key]) ? 1 : 0;
        if ($scope==='all') {
            foreach (['master','audit','security','approvals','lock'] as $key) $e[$key]=!empty($_POST[$key])?1:0;
            $previous=Editorial::settings();
            if (!empty($e['master']) && empty($previous['master']) && empty($_POST['confirm_enforcement']))
                self::redirect('settings','confirm_required');
            // Enabling a privileged workflow without persistent storage is unsafe.
            if (!empty($e['master']) && !self::tables_ready()) {
                Editorial::install();
                if (!self::tables_ready()) wp_die('Editorial tables unavailable; no settings were changed.',403);
            }
        }
        update_option(Modules::OPTION, Modules::sanitize($m), false);
        if ($scope==='all') update_option(Editorial::OPTION, Editorial::clean($e), false);
        self::redirect($scope==='worker'?'workers':'settings','module_saved');
    }

    public static function save_core(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden',403);
        check_admin_referer('nrg_save_core');
        $section=sanitize_key(wp_unslash($_POST['section']??''));
        if (!in_array($section,['cache','bots','cache_first'],true)) wp_die('Invalid settings area',400);
        $values=Settings::get_all();
        $bools=$section==='cache' ?
            ['query_collapse','ignore_request_no_cache','purge_home','purge_categories','purge_feeds','purge_sitemap'] :
            ($section==='cache_first'?['cache_first']:['enabled','dry_run']);
        foreach($bools as $name) $values[$name]=!empty($_POST[$name])?1:0;
        if ($section==='bots') {
            foreach (['origin_threshold','rest_limit','limit_404'] as $key) {
                if (isset($_POST[$key])) $values[$key]=max(1,(int)$_POST[$key]);
            }
        }
        $clean=Settings::sanitize($values);
        // Do not accidentally raise the hard-coded search limit or reset CIDRs.
        update_option(Settings::OPTION,$clean,false);
        if ($section==='bots') {
            $m=Modules::all();
            $m['bot']=!empty($_POST['bot_module'])?1:0;
            update_option(Modules::OPTION, Modules::sanitize($m),false);
        }
        $notice='saved';
        if($section==='cache'){
            $result=Htaccess::sync();
            if (empty($result['ok'])) $notice='htaccess_failed';
        }
        self::redirect($section==='cache_first'?'cache':$section,$notice);
    }

    public static function save_lock(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden',403);
        check_admin_referer('nrg_save_lock');
        $e=Editorial::settings();
        $e['lock']=!empty($_POST['lock'])?1:0;
        $e['lock_hours']=isset($_POST['lock_hours'])?(int)$_POST['lock_hours']:(int)$e['lock_hours'];
        $e['bypass_ids']=sanitize_text_field(wp_unslash($_POST['bypass_ids']??''));
        update_option(Editorial::OPTION, Editorial::clean($e),false);
        self::redirect('lock','saved');
    }

    private static function safe_csv($value): string {
        $value=(string)$value;
        // Prevent spreadsheet formula interpretation, including leading whitespace.
        return preg_match('/^\s*[=+@\-\t\r]/u',$value) ? "'".$value : $value;
    }

    public static function export_events(): void {
        if (!current_user_can('manage_options') || !Modules::on('reports')) wp_die('Forbidden',403);
        check_admin_referer('nrg_export_events');
        if (!self::tables_ready()) wp_die('Audit table missing; export unavailable.',503);
        $filters=self::filters();
        $alerts=!empty($_POST['alerts_only']);
        // Keyset pages bound row memory and avoid offset drift from concurrent inserts.
        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="newsroom-guard-audit-'.gmdate('Ymd-His').'.csv"');
        $out=fopen('php://output','w');
        fputcsv($out,['Time UTC','Action','Post ID','Actor user ID','Source','Client IP','Severity','Details JSON']);
        global $wpdb;
        $cursor=0; $remaining=5000;
        while ($remaining>0) {
            $limit=min(100,$remaining);
            $rows=self::events($filters,$alerts,$limit,0,$cursor);
            if ($wpdb->last_error!=='') {
                fputcsv($out,['','EXPORT INCOMPLETE','','','','','error','Database read failed']);
                break;
            }
            if (!$rows) break;
            foreach ($rows as $r) {
                $values=[$r->created_utc,$r->action,(int)$r->post_id,(int)$r->actor_id,
                    $r->source,$r->ip,$r->severity,$r->details];
                fputcsv($out,array_map([self::class,'safe_csv'],$values));
                $cursor=(int)$r->id; --$remaining;
            }
            if (count($rows)<$limit) break;
            unset($rows);
            if (connection_aborted()) break;
        }
        fclose($out);
        exit;
    }
}
