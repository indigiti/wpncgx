<?php
/** Explicit, reversible policy for cold plugin-owned historical metrics only. */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;
final class AutoloadPolicy {
    public const TARGET='ncg_visual_metrics_history';
    public const BACKUP='ncg_visual_history_autoload_rollback';
    public static function supported(): bool {
        return function_exists('wp_set_option_autoload')&&function_exists('wp_autoload_values_to_autoload');
    }
    private static function state(): ?bool {
        global $wpdb;
        $flag=$wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name=%s",self::TARGET));
        if (!is_string($flag)||$wpdb->last_error!=='') return null;
        return in_array($flag,wp_autoload_values_to_autoload(),true);
    }
    public static function disable(): bool {
        if (!current_user_can('manage_options')||!self::supported()) return false;
        $before=self::state();
        if ($before===null) return false;
        if (!$before) return true;
        if (!get_option(self::BACKUP,false) && !add_option(self::BACKUP,1,'',false)) return false;
        wp_set_option_autoload(self::TARGET,false);
        return self::state()===false;
    }
    public static function restore(): bool {
        if (!current_user_can('manage_options')||!self::supported()||!(bool)get_option(self::BACKUP,false)) return false;
        if (self::state()===null) return false;
        wp_set_option_autoload(self::TARGET,true);
        if (self::state()!==true) return false;
        delete_option(self::BACKUP);
        return true;
    }
}
