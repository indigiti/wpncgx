<?php
/** Real WordPress integration: authorization, bounded collection, and no-write reads. */
if (!defined('ABSPATH')||!class_exists('\NCG\VisualMetrics')) WP_CLI::error('Plugin required');
use NCG\VisualMetrics as M;
function vm_wp_assert($ok,$message) {if(!$ok)throw new RuntimeException($message);WP_CLI::log('PASS: '.$message);}
$admin=get_user_by('login','admin')->ID;
try {
    vm_wp_assert(!M::enabled(),'historical collector disabled by default');
    delete_option(M::HISTORY);delete_option(M::LOCK);
    M::collect();
    vm_wp_assert(M::history()===[],'disabled collector performs no sampling');
    update_option(M::ENABLED,1,false);
    wp_set_current_user($admin);
    M::collect();
    $h=M::history();
    vm_wp_assert(count($h)===1&&is_numeric($h[0]['values']['db_probe_ms']),'real scheduled database probe');
    M::collect();
    vm_wp_assert(count(M::history())===1,'same bucket not sampled again');
    $server=rest_get_server();
    $request=new WP_REST_Request('GET','/ncg/v1/visual-metrics');
    wp_set_current_user(0);
    $denied=$server->dispatch($request);
    vm_wp_assert(in_array($denied->get_status(),[401,403],true),'anonymous REST denied');
    wp_set_current_user($admin);
    $response=$server->dispatch($request);
    vm_wp_assert($response->get_status()===200&&count($response->get_data()['history'])===1,'administrator can read real history');
    vm_wp_assert(strpos($response->get_headers()['Cache-Control'],'no-store')!==false,'private response no-store');
    vm_wp_assert(M::history()===$h,'REST read does not append or modify history');
    $post=new WP_REST_Request('POST','/ncg/v1/visual-host-metrics');
    $post->set_header('content-type','application/json');
    $post->set_body('{"cpu_percent":42,"origin_requests":999}');
    vm_wp_assert(in_array($server->dispatch($post)->get_status(),[401,403],true),'host ingest disabled by default');
    define('NCG_METRICS_HOST_INGEST',true);
    wp_set_current_user(0);
    vm_wp_assert(in_array($server->dispatch($post)->get_status(),[401,403],true),'anonymous host ingest rejected');
    wp_set_current_user($admin);
    $import=$server->dispatch($post);
    vm_wp_assert($import->get_status()===202&&$import->get_data()['accepted']===['cpu_percent'],'admin import allowlist enforced');
    vm_wp_assert($server->dispatch($post)->get_status()===429,'host ingest throttle');
} finally {
    M::stop();
    foreach([M::ENABLED,M::HISTORY,M::LOCK,M::HOST,'ncg_visual_cpu_ticks'] as $option)delete_option($option);
}
WP_CLI::success('Visual intelligence integration passed');
