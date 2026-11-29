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
    $modules=get_option(\NCG\Modules::OPTION,[]);
    $editorial=get_option(\NCG\Editorial::OPTION,[]);
    M::collect();
    $h=M::history();
    vm_wp_assert(count($h)===1&&is_numeric($h[0]['values']['bot_enabled']),'real scheduled plugin state sample');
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
    vm_wp_assert($server->dispatch($post)->get_status()===404,'host ingestion route removed');
    vm_wp_assert(get_option(\NCG\Modules::OPTION,[])===$modules&&get_option(\NCG\Editorial::OPTION,[])===$editorial,'dashboard never modifies operational switches');
    $legacy=$h;
    $legacy[0]['values']['cpu_percent']=42;
    $legacy[0]['values']['db_probe_ms']=5;
    update_option(M::HISTORY,$legacy,false);
    update_option('ncg_visual_host_sample',['values'=>['cpu_percent'=>42]],false);
    update_option('ncg_visual_cpu_ticks',['total'=>42],false);
    delete_option('ncg_visual_scope_version');
    \NCG\VisualHistory::migrate();
    vm_wp_assert(get_option(M::HISTORY)===$h,'migration removes old host fields and preserves plugin history');
    vm_wp_assert(get_option('ncg_visual_host_sample',null)===null&&get_option('ncg_visual_cpu_ticks',null)===null,'legacy host data removed');
} finally {
    M::stop();
    foreach([M::ENABLED,M::HISTORY,M::LOCK,'ncg_visual_host_sample','ncg_visual_cpu_ticks','ncg_visual_scope_version'] as $option)delete_option($option);
}
WP_CLI::success('Visual intelligence integration passed');
