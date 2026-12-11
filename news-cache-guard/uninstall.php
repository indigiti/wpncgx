<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
// Only delete known cache records, never recursively remove operator-owned paths.
if (defined('NCG_SNAPSHOT_DIR')) {
    require_once __DIR__.'/includes/class-ncg-snapshot-storage.php';
    require_once __DIR__.'/includes/class-ncg-public-bundle.php';
    $storage=NCG\SnapshotStorage::configured();
    if ($storage) {
        $bundle=NCG\PublicBundle::open($storage->directory());
        $lock=$bundle?$bundle->lock(true):false;
        if (!$lock) wp_die('Snapshot storage busy. Disable the public route and retry uninstall.',503);
        try { $revoked=$bundle->revoke(); } finally { fclose($lock); }
        if (!$revoked || !$storage->clear()) wp_die('Snapshot cleanup failed. Disable the public route and retry uninstall.',503);
    } elseif (defined('NCG_PUBLIC_SNAPSHOTS') && NCG_PUBLIC_SNAPSHOTS===true) {
        wp_die('Public snapshot storage unavailable. Disable the HTTP route and public configuration first.',503);
    }
}
require_once __DIR__ . '/includes/class-ncg-settings.php';
require_once __DIR__ . '/includes/class-ncg-htaccess.php';
if (class_exists('NCG\\Htaccess')) { NCG\Htaccess::remove(); }
delete_option('ncg_settings');
// Private storage is operator-owned, never recursively delete an external path.
wp_clear_scheduled_hook('ncg_snapshot_warm');
wp_clear_scheduled_hook('ncg_snapshot_reconcile');
delete_option('ncg_snapshot_applied');
wp_clear_scheduled_hook('ncg_public_snapshot_refresh');
wp_unschedule_hook('ncg_snapshot_edge_purge');
delete_option('ncg_snapshot_edge_status');
delete_option('ncg_snapshot_enabled');
delete_option('ncg_snapshot_revision');
wp_clear_scheduled_hook('ncg_visual_metrics_sample');
delete_option('ncg_visual_metrics_enabled');
delete_option('ncg_visual_metrics_history');
delete_option('ncg_visual_metrics_lock');
delete_option('ncg_visual_host_sample');
delete_option('ncg_visual_cpu_ticks');
delete_option('ncg_visual_scope_version');

delete_option('ncg_snapshot_warm_progress');
delete_option('ncg_snapshot_warm_profile');
delete_option('ncg_visual_history_autoload_rollback');
