<?php
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

/** Storage layer; never reads operational settings or changes security modules. */
final class VisualHistory {
    public const OPTION='ncg_visual_metrics_history';
    public const LOCK='ncg_visual_metrics_lock';
    public static function history(): array {
        $raw=get_option(self::OPTION,[]);
        if (!is_array($raw)) return [];
        $out=[];$cutoff=time()-7*86400;
        foreach (array_slice($raw,-VisualSchema::LIMIT) as $row) {
            if (!is_array($row)||!is_int($row['time']??null)||$row['time']<$cutoff||
                $row['time']>time()||!is_array($row['values']??null)) continue;
            $out[$row['time']]=['time'=>$row['time'],'values'=>VisualSchema::normalize($row['values'])];
        }
        ksort($out);return array_values($out);
    }
    public static function collect(callable $source): void {
        $token=wp_generate_uuid4();
        if (!add_option(self::LOCK,$token,'',false)) return;
        try {
            $history=self::history();$now=time();$last=end($history);
            if (is_array($last)&&intdiv($last['time'],VisualSchema::INTERVAL)===intdiv($now,VisualSchema::INTERVAL)) return;
            $row=['time'=>$now,'values'=>VisualSchema::normalize($source())];
            update_option(self::OPTION,VisualSchema::append($history,$row),false);
        } finally {
            if (get_option(self::LOCK)===$token) delete_option(self::LOCK);
        }
    }

    /** One-time upgrade from 1.4.0-rc1: retain plugin values, remove retired host data.
     * Called only from an authorized admin request, never from public bootstrap.
     */
    public static function migrate(): void {
        if ((int)get_option('ncg_visual_scope_version',0)===2) return;
        $token=wp_generate_uuid4();
        if (!add_option(self::LOCK,$token,'',false)) return;
        try {
            update_option(self::OPTION,self::history(),false);
            delete_option('ncg_visual_host_sample');
            delete_option('ncg_visual_cpu_ticks');
            update_option('ncg_visual_scope_version',2,false);
        } finally {
            if (get_option(self::LOCK)===$token) delete_option(self::LOCK);
        }
    }
}
