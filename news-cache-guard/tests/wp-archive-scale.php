<?php
/** CI-only synthetic large archive. Never run against production. */
if (!defined('ABSPATH') || getenv('GITHUB_ACTIONS')!=='true' ||
    DB_NAME!=='editorial_test' || realpath(ABSPATH)!=='/tmp/ncg-wp-test' ||
    get_option('home')!=='http://localhost:8080') {
    WP_CLI::error('Disposable CI WordPress database required.');
}
global $wpdb;
$report=[];
$fixture=0;
for ($batch=1;$batch<=100;$batch++) {
    // MariaDB sequence storage engine supplies bounded batches without PHP arrays.
    $sql=$wpdb->prepare("INSERT INTO {$wpdb->posts}
        (post_author,post_date,post_date_gmt,post_content,post_title,post_excerpt,
         post_status,comment_status,ping_status,post_password,post_name,to_ping,pinged,
         post_modified,post_modified_gmt,post_content_filtered,post_parent,guid,menu_order,post_type,post_mime_type,comment_count)
        SELECT 1,'2025-01-01 00:00:00','2025-01-01 00:00:00',REPEAT('fixture ',16),
         'Archive fixture','','publish','closed','closed','',CONCAT('ncg-archive-',%d,'-',seq),'','',
         '2025-01-01 00:00:00','2025-01-01 00:00:00','',0,'',0,'post','',0
         FROM seq_1_to_10000",$batch);
    if ($wpdb->query($sql)!==10000) WP_CLI::error('Archive fixture insert failed: '.$wpdb->last_error);
    $fixture+=10000;
    if ($batch!==50 && $batch!==100) continue;
    $start=microtime(true);
    $q0=get_num_queries();
    $query=new WP_Query(['post_type'=>'post','post_status'=>'publish','posts_per_page'=>20,
        'no_found_rows'=>true,'fields'=>'ids','ignore_sticky_posts'=>true,
        'update_post_meta_cache'=>false,'update_post_term_cache'=>false,'cache_results'=>false,
        'orderby'=>['date'=>'DESC','ID'=>'DESC']]);
    if (count($query->posts)!==20 || stripos($query->request,'SQL_CALC_FOUND_ROWS')!==false)
        WP_CLI::error('Bounded latest archive query failed.');
    $elapsed=(microtime(true)-$start)*1000;
    $queries=get_num_queries()-$q0;
    $plan=$wpdb->get_results('EXPLAIN '.$query->request,ARRAY_A);
    if (!$plan || $wpdb->last_error) WP_CLI::error('Archive EXPLAIN unavailable.');
    $ids=array_map('intval',$query->posts);
    $start=microtime(true);
    $snapshot=\NCG\SnapshotEngine::latest(20);
    $snapshot_ms=(microtime(true)-$start)*1000;
    if (count($snapshot)!==20 || count(array_unique($snapshot))!==20)
        WP_CLI::error('Bounded snapshot candidate lookup failed.');
    $report[]=['fixture_posts'=>$fixture,'latest_ms'=>$elapsed,'queries'=>$queries,
        'snapshot_latest_ms'=>$snapshot_ms,'peak_bytes'=>memory_get_peak_usage(true),'explain'=>$plan];
    file_put_contents('/tmp/ncg-archive-scale.json',wp_json_encode($report,JSON_PRETTY_PRINT));
    WP_CLI::log('PASS: '.$fixture.' synthetic posts; bounded latest and snapshot candidates.');
}
WP_CLI::success('Archive-scale fixture complete; isolated database discarded by CI.');
