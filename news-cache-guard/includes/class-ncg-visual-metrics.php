<?php
/** Bounded scheduled telemetry; no per-visitor measurement or writes. */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

final class VisualMetrics {
    public const EVENT='ncg_visual_metrics_sample';
    public const ENABLED='ncg_visual_metrics_enabled';
    public const HISTORY='ncg_visual_metrics_history';
    public const LOCK='ncg_visual_metrics_lock';
    public const HOST='ncg_visual_host_sample';
    public const LIMIT=672;
    public const INTERVAL=900;
    public const KEYS=[
        'origin_requests','blocked_429','blocked_403','would_block','scanner_rejected',
        'php_mib','php_peak_mib','sample_sql_count','db_probe_ms',
        'redis_mib','redis_max_mib','redis_ops','redis_evicted','redis_hits','redis_misses',
        'db_queries_total','db_slow_total','db_threads','cpu_percent','ram_percent','disk_percent',
        'cache_hit_percent','edge_hit_percent','origin_latency_ms','bandwidth_bytes',
        'snapshot_slots','snapshot_bytes','snapshot_pending','public_articles','public_lease_seconds',
        'edge_purge_ok','object_cache','lite_speed','breeze','worker_enabled',
        'cron_delay_seconds','public_configured','snapshot_enabled'
    ];
    public static function boot(): void {
        add_filter('cron_schedules',static function(array $s): array {
            $s['ncg_visual_15m']=['interval'=>self::INTERVAL,'display'=>'Newsroom Guard 15 minutes'];
            return $s;
        });
        add_action(self::EVENT,[self::class,'collect']);
        add_action('rest_api_init',[self::class,'routes']);
        add_action('admin_post_ncg_visual_settings',[self::class,'settings']);
        add_action('admin_post_ncg_visual_export',[self::class,'export']);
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
    /** Strip arbitrary provider fields, strings, secrets and impossible values. */
    public static function normalize(array $raw): array {
        $out=[];
        foreach (self::KEYS as $key) {
            $v=$raw[$key]??null;
            if (!is_int($v)&&!is_float($v)) {$out[$key]=null;continue;}
            if (!is_finite((float)$v)||$v<0||$v>1e16||
                (substr($key,-8)==='_percent'&&$v>100)) {$out[$key]=null;continue;}
            $out[$key]=round($v,3);
        }
        return $out;
    }
    public static function history(): array {
        $raw=get_option(self::HISTORY,[]);
        if (!is_array($raw)) return [];
        $out=[];$cutoff=time()-7*86400;
        foreach (array_slice($raw,-self::LIMIT) as $row) {
            if (!is_array($row)||!is_int($row['time']??null)||$row['time']<$cutoff||
                $row['time']>time()||!is_array($row['values']??null)) continue;
            $out[$row['time']]=['time'=>$row['time'],'values'=>self::normalize($row['values'])];
        }
        ksort($out);return array_values($out);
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
        if (in_array($key,['origin_requests','blocked_429','blocked_403','would_block','scanner_rejected'],true)
            &&gmdate('Ymd',$a['time'])!==gmdate('Ymd',$b['time'])) return null;
        return (float)($y-$x);
    }
    public static function collect(): void {
        if (!self::enabled()) return;
        // WordPress's unique option insertion is the cross-request acquisition.
        // No automatic lock stealing; an interrupted worker is visibly stale.
        $token=wp_generate_uuid4();
        if (!add_option(self::LOCK,$token,'',false)) return;
        try {
            $history=self::history();$now=time();$last=end($history);
            if (is_array($last)&&intdiv($last['time'],self::INTERVAL)===intdiv($now,self::INTERVAL)) return;
            $row=['time'=>$now,'values'=>self::sample()];
            update_option(self::HISTORY,self::append($history,$row),false);
        } finally {
            if (get_option(self::LOCK)===$token) delete_option(self::LOCK);
        }
    }
    public static function current(): array {
        $d=SnapshotEngine::diagnostics();$v=[];
        foreach (['origin_requests'=>'origin_requests','blocked_429'=>'429','blocked_403'=>'403',
            'would_block'=>'would_block','scanner_rejected'=>'scanner_rejected'] as $k=>$name)
            $v[$k]=Counter::stat_sample($name);
        $v['object_cache']=Counter::available()?1:0;
        $v['lite_speed']=LiteSpeed::detected()?1:0;
        $breeze=in_array('breeze/breeze.php',(array)get_option('active_plugins',[]),true);
        if (is_multisite()) $breeze=$breeze||array_key_exists('breeze/breeze.php',(array)get_site_option('active_sitewide_plugins',[]));
        $v['breeze']=$breeze?1:0;
        $v['worker_enabled']=Modules::on('worker')?1:0;
        $v['snapshot_enabled']=SnapshotEngine::enabled()?1:0;
        if ($d) {
            $v['snapshot_slots']=$d['records'];$v['snapshot_bytes']=$d['bytes'];
            $v['snapshot_pending']=$d['pending']?1:0;$v['public_configured']=$d['public_configured']?1:0;
        }
        $bundle=PublicDelivery::configured();
        if ($bundle) {
            $public=$bundle->read();
            if ($public) {
                $v['public_articles']=count($public['data']['articles']??[]);
                $v['public_lease_seconds']=max(0,$public['expires']-time());
            }
        }
        $edge=get_option('ncg_snapshot_edge_status',[]);
        if (is_array($edge)&&isset($edge['ok'])) $v['edge_purge_ok']=$edge['ok']?1:0;
        $next=wp_next_scheduled(self::EVENT);
        if ($next) $v['cron_delay_seconds']=max(0,time()-$next);
        return self::normalize($v);
    }
    private static function sample(): array {
        global $wpdb;
        $v=self::current();
        // Explicitly measure a single trivial query, not all site SQL.
        $start=hrtime(true);$result=$wpdb->get_var('SELECT 1');
        if ((string)$result==='1') $v['db_probe_ms']=(hrtime(true)-$start)/1e6;
        if (defined('NCG_METRICS_DB_GLOBAL')&&NCG_METRICS_DB_GLOBAL===true) {
            $old=$wpdb->suppress_errors(true);
            try {
                $rows=$wpdb->get_results("SHOW GLOBAL STATUS WHERE Variable_name IN ('Questions','Slow_queries','Threads_connected')",ARRAY_A);
                $map=['Questions'=>'db_queries_total','Slow_queries'=>'db_slow_total','Threads_connected'=>'db_threads'];
                foreach ((array)$rows as $r) if (isset($map[$r['Variable_name']])&&is_numeric($r['Value']))
                    $v[$map[$r['Variable_name']]]=(float)$r['Value'];
            } finally {$wpdb->suppress_errors($old);}
        }
        $v=array_replace($v,self::host(),self::redis());
        // Trusted local integration point: host-scoped numeric telemetry only.
        // No arbitrary URLs or API credentials are stored by the dashboard.
        $import=get_option(self::HOST,[]);
        $external=is_array($import)&&isset($import['time'],$import['values'])&&
            $import['time']>=time()-2*self::INTERVAL&&$import['time']<=time()&&is_array($import['values'])
            ? $import['values']: [];
        $external=apply_filters('ncg_visual_host_metrics',$external);
        if (is_array($external)) foreach (['cpu_percent','ram_percent','disk_percent','cache_hit_percent',
            'edge_hit_percent','origin_latency_ms','bandwidth_bytes','redis_mib','redis_max_mib','redis_ops',
            'redis_evicted','redis_hits','redis_misses'] as $key)
            if (isset($external[$key])) $v[$key]=$external[$key];
        $v['php_mib']=memory_get_usage(true)/1048576;
        $v['php_peak_mib']=memory_get_peak_usage(true)/1048576;
        $v['sample_sql_count']=get_num_queries();
        return self::normalize($v);
    }
    private static function host(): array {
        if (!defined('NCG_METRICS_LOCAL_HOST')||NCG_METRICS_LOCAL_HOST!==true) return [];
        $v=[];
        $mem=@file_get_contents('/proc/meminfo',false,null,0,8192);
        if (is_string($mem)&&preg_match('/^MemTotal:\s+(\d+)/m',$mem,$t)&&
            preg_match('/^MemAvailable:\s+(\d+)/m',$mem,$a)&&(int)$t[1]>0)
            $v['ram_percent']=100*(1-(int)$a[1]/(int)$t[1]);
        $total=@disk_total_space(ABSPATH);$free=@disk_free_space(ABSPATH);
        if ($total>0&&$free!==false) $v['disk_percent']=100*(1-$free/$total);
        // CPU usage from differences in /proc/stat ticks, not load average.
        $stat=@file_get_contents('/proc/stat',false,null,0,4096);
        if (is_string($stat)&&preg_match('/^cpu\s+([0-9 \t]+)/m',$stat,$m)) {
            $ticks=array_map('intval',preg_split('/\s+/',trim($m[1])));
            if (count($ticks)>=8) {
                $total=array_sum(array_slice($ticks,0,8));$idle=$ticks[3]+$ticks[4];
                $prev=get_option('ncg_visual_cpu_ticks',[]);
                if (isset($prev['total'],$prev['idle'],$prev['time'])&&$total>$prev['total']&&
                    $idle>=$prev['idle']&&time()-$prev['time']<=2*self::INTERVAL) {
                    $dt=$total-$prev['total'];$di=$idle-$prev['idle'];
                    if ($di<=$dt) $v['cpu_percent']=100*(1-$di/$dt);
                }
                update_option('ncg_visual_cpu_ticks',['total'=>$total,'idle'=>$idle,'time'=>time()],false);
            }
        }
        return $v;
    }
    private static function redis(): array {
        if (!defined('NCG_METRICS_REDIS_SOCKET')||!is_string(NCG_METRICS_REDIS_SOCKET)||
            !class_exists('\Redis')) return [];
        $v=[];$r=null;
        try {
            $r=new \Redis();
            if (!$r->connect(NCG_METRICS_REDIS_SOCKET,0,0.25,null,0,0.25)) return [];
            if (defined('NCG_METRICS_REDIS_AUTH')&&!$r->auth(NCG_METRICS_REDIS_AUTH)) return [];
            $map=['used_memory'=>'redis_mib','maxmemory'=>'redis_max_mib','instantaneous_ops_per_sec'=>'redis_ops',
                'evicted_keys'=>'redis_evicted','keyspace_hits'=>'redis_hits','keyspace_misses'=>'redis_misses'];
            foreach (['memory','stats'] as $section) {
                $info=$r->info($section);
                foreach ($map as $source=>$target) if (isset($info[$source])&&is_numeric($info[$source]))
                    $v[$target]=(float)$info[$source]/(in_array($source,['used_memory','maxmemory'],true)?1048576:1);
            }
        } catch (\Throwable $e) {return [];}
        finally {if ($r) {try {$r->close();} catch (\Throwable $e) {}}}
        return $v;
    }
    public const EXTERNAL_KEYS=['cpu_percent','ram_percent','disk_percent','cache_hit_percent',
        'edge_hit_percent','origin_latency_ms','bandwidth_bytes','redis_mib','redis_max_mib',
        'redis_ops','redis_evicted','redis_hits','redis_misses'];
    public static function import(array $raw): array {
        return array_intersect_key(self::normalize($raw),array_flip(self::EXTERNAL_KEYS));
    }
    public static function routes(): void {
        register_rest_route('ncg/v1','/visual-host-metrics',[
            'methods'=>'POST',
            'permission_callback'=>static function(): bool {
                return defined('NCG_METRICS_HOST_INGEST')&&NCG_METRICS_HOST_INGEST===true&&
                    self::enabled()&&current_user_can('manage_options');
            },
            'callback'=>static function(\WP_REST_Request $req) {
                if (strlen($req->get_body())>4096) return new \WP_Error('ncg_metrics_size','Payload too large',['status'=>413]);
                $raw=$req->get_json_params();
                if (!is_array($raw)) return new \WP_Error('ncg_metrics_body','Numeric JSON object required',['status'=>400]);
                $now=time();$old=get_option(self::HOST,[]);
                if (is_array($old)&&isset($old['time'])&&$now-$old['time']<60)
                    return new \WP_Error('ncg_metrics_rate','Wait at least 60 seconds',['status'=>429]);
                $values=array_filter(self::import($raw),static function($v):bool {return $v!==null;});
                if (!$values) return new \WP_Error('ncg_metrics_empty','No valid allowlisted measurements',['status'=>400]);
                update_option(self::HOST,['time'=>$now,'values'=>$values],false);
                $r=new \WP_REST_Response(['accepted'=>array_keys($values),'time'=>$now],202);
                $r->header('Cache-Control','private, no-store');return $r;
            }
        ]);
        register_rest_route('ncg/v1','/visual-metrics',[
            'methods'=>'GET','permission_callback'=>static function(): bool {return current_user_can('manage_options');},
            'callback'=>static function() {
                $r=new \WP_REST_Response(self::payload());
                $r->header('Cache-Control','private, no-store, max-age=0');return $r;
            }
        ]);
    }
    public static function payload(): array {
        $history=self::history();$last=end($history);
        return ['enabled'=>self::enabled(),'time'=>time(),'interval'=>self::INTERVAL,
            'history'=>$history,'current'=>self::current(),
            'stale'=>!is_array($last)||time()-$last['time']>2*self::INTERVAL];
    }
    public static function export(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden',403);
        check_admin_referer('ncg_visual_export');
        $format=isset($_GET['format'])&&$_GET['format']==='csv'?'csv':'json';
        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="newsroom-metrics.'.$format.'"');
        if ($format==='json') {
            header('Content-Type: application/json; charset=utf-8');
            echo wp_json_encode(self::payload());exit;
        }
        header('Content-Type: text/csv; charset=utf-8');
        $fp=fopen('php://output','w');
        fputcsv($fp,array_merge(['utc'],self::KEYS));
        foreach (self::history() as $row) fputcsv($fp,array_merge([gmdate('c',$row['time'])],array_values($row['values'])));
        fclose($fp);exit;
    }
}
