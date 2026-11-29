<?php
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

/** Composition/lifecycle layer. Operational modules never depend on dashboard data. */
require_once __DIR__.'/class-ncg-visual-schema.php';
require_once __DIR__.'/class-ncg-visual-history.php';
require_once __DIR__.'/class-ncg-visual-source.php';
require_once __DIR__.'/class-ncg-visual-access.php';

final class VisualMetrics {
    public const EVENT='ncg_visual_metrics_sample';
    public const ENABLED='ncg_visual_metrics_enabled';
    public const HISTORY=VisualHistory::OPTION;
    public const LOCK=VisualHistory::LOCK;
    public const LIMIT=VisualSchema::LIMIT;
    public const INTERVAL=VisualSchema::INTERVAL;
    public const KEYS=VisualSchema::KEYS;
    public static function boot(): void {
        add_filter('cron_schedules',static function(array $s): array {
            $s['ncg_visual_15m']=['interval'=>self::INTERVAL,'display'=>'Newsroom Guard 15 minutes'];
            return $s;
        });
        add_action(self::EVENT,[self::class,'collect']);
        add_action('rest_api_init',[VisualAccess::class,'routes']);
        add_action('admin_init',static function(): void {
            if (!current_user_can('manage_options')) return;
            if (!isset($_GET['page']) || $_GET['page']!=='newsroom-guard') return;
            try { VisualHistory::migrate(); } catch (\Throwable $e) { /* Retry on next authorized view. */ }
        });
        add_action('admin_post_ncg_visual_settings',[self::class,'settings']);
        add_action('admin_post_ncg_visual_export',[VisualAccess::class,'export']);
    }
    public static function enabled(): bool {return (bool)get_option(self::ENABLED,false);}
    public static function stop(): void {wp_clear_scheduled_hook(self::EVENT); update_option(self::ENABLED,0,false);}
    public static function settings(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden',403);
        check_admin_referer('ncg_visual_settings');
        $on=!empty($_POST['enabled']);
        update_option(self::ENABLED,$on?1:0,false);
        if ($on) {
            if (!wp_next_scheduled(self::EVENT)) wp_schedule_event(time()+30,'ncg_visual_15m',self::EVENT);
            self::collect();
        } else self::stop();
        wp_safe_redirect(Dashboard::url('overview'));exit;
    }
    public static function normalize(array $raw): array {return VisualSchema::normalize($raw);}
    public static function history(): array {return VisualHistory::history();}
    public static function append(array $history,array $row): array {return VisualSchema::append($history,$row);}
    public static function delta(array $a,array $b,string $key): ?float {return VisualSchema::delta($a,$b,$key);}
    public static function current(): array {return VisualSource::current();}
    public static function collect(): void {
        if (!self::enabled()) return;
        try {VisualHistory::migrate(); VisualHistory::collect([VisualSource::class,'current']);}
        catch (\Throwable $e) { /* Monitoring is non-critical; stale sample is visible. */ }
    }
    public static function payload(): array {
        $history=self::history();$last=end($history);
        return ['enabled'=>self::enabled(),'time'=>time(),'interval'=>self::INTERVAL,
            'history'=>$history,'current'=>self::current(),
            'stale'=>!is_array($last)||time()-$last['time']>2*self::INTERVAL];
    }
}
