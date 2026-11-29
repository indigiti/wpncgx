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
