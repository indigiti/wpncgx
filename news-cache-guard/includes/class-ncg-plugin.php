<?php

declare(strict_types=1);

namespace NCG;

if (!defined('ABSPATH')) exit;

final class Plugin {
    private static ?self $instance = null;
    private Guard $guard;
    private Purger $purger;
    private Admin $admin;

    public static function instance(): self {
        return self::$instance ??= new self();
    }

    public function boot(): void {
        // Register option invalidation before other modules read the same settings.
        Settings::boot();
        Modules::boot();
        $this->guard = new Guard();
        $this->purger = new Purger();
        GitHubUpdates::boot();
        WorkerGuard::boot();
        Editorial::boot();
        PostHistory::boot();
        MediaPolicy::boot();
        if (is_admin()) { EditorialAdmin::boot(); Dashboard::boot(); }
        $this->guard->boot();
        $this->purger->boot();
        SnapshotEngine::boot();
        PublicDelivery::boot();
        SnapshotCacheAdapter::boot();
        if (is_admin()) {
            $this->admin = new Admin();
            $this->admin->boot();
        }
        // Monitoring is a non-critical consumer, loaded after protection and publishing hooks.
        // Never swallow exceptions from the operational modules themselves.
        self::boot_visual();
    }

    private static function boot_visual(): void {
        try {
            require_once NCG_DIR . 'includes/class-ncg-visual-metrics.php';
            VisualMetrics::boot();
        } catch (\Throwable $e) {
            // An unavailable monitor must not prevent core modules from registering.
            // The overview retains its existing server-rendered operational controls.
            if (!defined('NCG_VISUAL_BOOT_FAILED')) define('NCG_VISUAL_BOOT_FAILED', true);
        }
    }

    public static function activate(): void {
        if (get_option(Settings::OPTION, null) === null) {
            add_option(Settings::OPTION, Settings::defaults(), '', false);
        }
        Htaccess::sync();
        // Optional editorial storage is created on activation; enforcement remains off.
        Editorial::install();
        PostHistory::install();
    }

    public static function deactivate(): void {
        Editorial::deactivate();
        SnapshotEngine::deactivate();
        wp_clear_scheduled_hook('ncg_visual_metrics_sample');
        update_option('ncg_visual_metrics_enabled',0,false);
        // Preserve settings and cache-key rules on deactivation to avoid surprise cache fragmentation.
        // Use the admin Query Collapse toggle + Sync button before deactivation if you want the marker removed.
    }
}
