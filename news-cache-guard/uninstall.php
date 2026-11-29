<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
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
