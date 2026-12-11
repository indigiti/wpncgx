<?php
// Ephemeral CI PHP server only. No plugin dependency and no production collector.
declare(strict_types=1);
if (!defined('DISABLE_WP_CRON')) define('DISABLE_WP_CRON',true);
if (($_SERVER['HTTP_X_NCG_BENCHMARK']??'')!=='1') return;
$start=hrtime(true);
$usage=getrusage();
register_shutdown_function(static function() use($start,$usage): void {
    $end=getrusage();
    $cpu=0;
    foreach(['ru_utime','ru_stime'] as $key) {
        $cpu+=(($end[$key.'.tv_sec']??0)-($usage[$key.'.tv_sec']??0))*1000000+
              (($end[$key.'.tv_usec']??0)-($usage[$key.'.tv_usec']??0));
    }
    $path=getenv('NCG_REQUEST_REPORT');
    if (is_string($path)&&$path!=='') {
        file_put_contents($path,json_encode([
            'wall_ms'=>(hrtime(true)-$start)/1000000,'cpu_ms'=>$cpu/1000,
            'peak_bytes'=>memory_get_peak_usage(),
            'queries'=>function_exists('get_num_queries')?get_num_queries():null,
            'status'=>http_response_code()
        ])."\n",FILE_APPEND|LOCK_EX);
    }
});
