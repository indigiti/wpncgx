<?php
/** Real WordPress/MariaDB smoke tests, isolated CI site. */
if (!defined('ABSPATH') || !class_exists('\NCG\SnapshotEngine')) WP_CLI::error('Plugin required');
use NCG\SnapshotEngine as Engine;
function ncg_snap_assert($ok,$message) {
    if (!$ok) throw new RuntimeException($message);
    WP_CLI::log('PASS: '.$message);
}
$id=0; $cat=0;
try {
    wp_set_current_user(get_user_by('login','admin')->ID);
    ncg_snap_assert(!Engine::enabled(),'disabled by default');
    ncg_snap_assert(\NCG\SnapshotStorage::configured()!==null,'private storage configured');
    update_option(Engine::ENABLED,1,false);
    Engine::invalidate();
    $term=wp_insert_term('NCG snapshot '.wp_generate_password(8,false),'category');
    ncg_snap_assert(!is_wp_error($term),'category fixture');
    $cat=(int)$term['term_id'];
    $id=wp_insert_post(['post_title'=>'Snapshot original','post_content'=>'Original article',
        'post_status'=>'publish','post_category'=>[$cat]],true);
    ncg_snap_assert(!is_wp_error($id)&&$id>0,'published fixture');
    ncg_snap_assert(Engine::article($id)['content']==='Original article','article read model');
    ncg_snap_assert(Engine::latest(10,$cat)===[$id],'category selection');
    ncg_snap_assert(Engine::latest(10,$cat)===[$id],'warm selection');
    ncg_snap_assert(Engine::diagnostics()['records']>0,'snapshots stored');
    wp_update_post(['ID'=>$id,'post_content'=>'Corrected article']);
    ncg_snap_assert(Engine::article($id)['content']==='Corrected article','correction');
    wp_update_post(['ID'=>$id,'post_password'=>'secret']);
    ncg_snap_assert(Engine::article($id)===null,'password exclusion');
    ncg_snap_assert(Engine::latest(10,$cat)===[],'password listing exclusion');
    wp_update_post(['ID'=>$id,'post_password'=>'','post_status'=>'private']);
    ncg_snap_assert(Engine::article($id)===null,'private exclusion');
    wp_update_post(['ID'=>$id,'post_status'=>'draft']);
    ncg_snap_assert(Engine::article($id)===null,'draft exclusion');
    ncg_snap_assert(Engine::latest(10,$cat)===[],'draft listing exclusion');
    wp_publish_post($id);
    ncg_snap_assert(Engine::latest(10,$cat)===[$id],'republish');
    wp_set_post_categories($id,[(int)get_option('default_category')]);
    ncg_snap_assert(Engine::latest(10,$cat)===[],'old category invalidation');
    wp_delete_post($id,true);
    ncg_snap_assert(Engine::article($id)===null,'deleted article');
    $id=0;
    update_option(\NCG\ResourceBudget::OPTION,'conservative',false);
    $extra=[];
    try {
        for($i=0;$i<8;$i++) {
            $new=wp_insert_post(['post_title'=>'Warm fixture '.$i,'post_content'=>'fixture','post_status'=>'publish'],true);
            ncg_snap_assert(!is_wp_error($new)&&$new>0,'warm fixture created');$extra[]=$new;
        }
        Engine::invalidate(); Engine::warm();
        $state=get_option(Engine::PROGRESS,[]);
        ncg_snap_assert(is_array($state)&&($state['next']??0)===5,'bounded warm checkpoint');
        ncg_snap_assert(Engine::diagnostics()['pending'],'partial generation pending');
        $previous=$state['revision'];
        Engine::invalidate(); Engine::reconcile();
        $state=get_option(Engine::PROGRESS,[]);
        ncg_snap_assert(($state['revision']??'')!==$previous,'new revision discards stale checkpoint');
        for($i=0;$i<5&&Engine::diagnostics()['pending'];$i++) Engine::reconcile();
        ncg_snap_assert(!Engine::diagnostics()['pending']&&!get_option(Engine::PROGRESS,false),'generation resumed and completed');
    } finally {foreach($extra as $new) wp_delete_post($new,true);delete_option(\NCG\ResourceBudget::OPTION);}
    Engine::warm();
    ncg_snap_assert(Engine::purge(),'clear slots');
    ncg_snap_assert(Engine::diagnostics()['records']===0,'empty after purge');
} finally {
    if (is_int($id)&&$id>0) wp_delete_post($id,true);
    if ($cat>0) wp_delete_term($cat,'category');
    Engine::deactivate();
    delete_option(Engine::REVISION);
    delete_option(Engine::ENABLED);
}
WP_CLI::success('Snapshot integration checks passed');
