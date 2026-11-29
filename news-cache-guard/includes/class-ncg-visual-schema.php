<?php
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

/** Numeric contract shared by collector, history, API and export. No host telemetry. */
final class VisualSchema {
    public const LIMIT=672;
    public const INTERVAL=900;
    public const KEYS=['origin_requests','blocked_429','blocked_403','would_block','scanner_rejected','xmlrpc_rejected','origin_404','protected_origins','fresh_regeneration_permission','snapshot_slots','snapshot_bytes','snapshot_pending','public_articles','public_lease_seconds','edge_purge_ok','object_cache','lite_speed','breeze','worker_enabled','cron_delay_seconds','public_configured','snapshot_enabled','bot_enabled','reports_enabled','post_history_enabled','editorial_enabled','media_uploads_enabled','category_creation_enabled','featured_alt_enabled','edge_configured'];
    public static function normalize(array $raw): array {
        $out=[];
        foreach (self::KEYS as $key) {
            $v=$raw[$key]??null;
            if (!is_int($v)&&!is_float($v)) {$out[$key]=null;continue;}
            if (!is_finite((float)$v)||$v<0||$v>1e16) {$out[$key]=null;continue;}
            $binary=['snapshot_pending','edge_purge_ok','object_cache','lite_speed','breeze','worker_enabled','public_configured','snapshot_enabled','bot_enabled','reports_enabled','post_history_enabled','editorial_enabled','media_uploads_enabled','category_creation_enabled','featured_alt_enabled','edge_configured'];
            if (in_array($key,$binary,true)&&$v!==0&&$v!==1&&$v!==0.0&&$v!==1.0) {$out[$key]=null;continue;}
            $out[$key]=round($v,3);
        }
        return $out;
    }
    public static function append(array $history,array $row): array {
        $bucket=intdiv($row['time'],self::INTERVAL);
        $last=end($history);
        if (is_array($last)&&intdiv($last['time'],self::INTERVAL)>=$bucket) return $history;
        $history[]=$row;
        return array_slice($history,-self::LIMIT);
    }
    /** UTC counter deltas only when both readings exist and did not reset. */
    public static function delta(array $a,array $b,string $key): ?float {
        $x=$a['values'][$key]??null;$y=$b['values'][$key]??null;
        if (!is_numeric($x)||!is_numeric($y)||$y<$x||$b['time']<=$a['time']) return null;
        if (in_array($key,['origin_requests','blocked_429','blocked_403','would_block','scanner_rejected','xmlrpc_rejected','origin_404','protected_origins','fresh_regeneration_permission'],true)
            &&gmdate('Ymd',$a['time'])!==gmdate('Ymd',$b['time'])) return null;
        return (float)($y-$x);
    }
}
