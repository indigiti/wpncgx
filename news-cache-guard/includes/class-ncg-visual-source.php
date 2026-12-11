<?php
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

/** Operational read adapters. A failing adapter leaves only its own metrics unavailable. */
final class VisualSource {
    public static function isolated(callable $source): array {
        try {
            $value=$source();
            return is_array($value)?$value:[];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function current(): array {
        $v=[];
        $v+=self::isolated(static function(): array {
            $out=[];
            $map=['origin_requests'=>'origin_requests','blocked_429'=>'429','blocked_403'=>'403',
                'would_block'=>'would_block','scanner_rejected'=>'scanner_rejected','xmlrpc_rejected'=>'xmlrpc_rejected',
                'origin_404'=>'origin_404','protected_origins'=>'protected_origins',
                'fresh_regeneration_permission'=>'fresh_regeneration_permission'];
            $samples=Counter::stat_samples(array_values($map));
            foreach ($map as $key=>$name) $out[$key]=$samples[$name]??null;
            return $out;
        });
        $v+=self::isolated(static function(): array {
            $breeze=in_array('breeze/breeze.php',(array)get_option('active_plugins',[]),true);
            if (is_multisite()) $breeze=$breeze||array_key_exists('breeze/breeze.php',(array)get_site_option('active_sitewide_plugins',[]));
            return ['object_cache'=>Counter::available()?1:0,'lite_speed'=>LiteSpeed::detected()?1:0,'breeze'=>$breeze?1:0];
        });
        $v+=self::isolated(static function(): array {
            $out=[];
            foreach (['worker','bot','reports','post_history','media_uploads','category_creation','featured_alt'] as $module)
                $out[$module.'_enabled']=Modules::on($module)?1:0;
            $out['editorial_enabled']=!empty(Editorial::settings()['master'])?1:0;
            return $out;
        });
        $v+=self::isolated(static function(): array {
            $out=['snapshot_enabled'=>SnapshotEngine::enabled()?1:0,'edge_configured'=>SnapshotCacheAdapter::configured()?1:0];
            $d=SnapshotEngine::diagnostics();
            if ($d) {
                $out['snapshot_slots']=$d['records'];$out['snapshot_bytes']=$d['bytes'];
                $out['snapshot_pending']=$d['pending']?1:0;$out['public_configured']=$d['public_configured']?1:0;
            }
            return $out;
        });
        $v+=self::isolated(static function(): array {
            $bundle=PublicDelivery::configured();$public=$bundle?$bundle->read():null;
            if (!$public) return [];
            return ['public_articles'=>count($public['data']['articles']??[]),
                'public_lease_seconds'=>max(0,$public['expires']-time())];
        });
        $v+=self::isolated(static function(): array {
            $edge=get_option('ncg_snapshot_edge_status',[]);
            $out=[];
            if (is_array($edge)&&isset($edge['ok'])) $out['edge_purge_ok']=$edge['ok']?1:0;
            $next=wp_next_scheduled(VisualMetrics::EVENT);
            if ($next) $out['cron_delay_seconds']=max(0,time()-$next);
            return $out;
        });
        return VisualSchema::normalize($v);
    }
}
