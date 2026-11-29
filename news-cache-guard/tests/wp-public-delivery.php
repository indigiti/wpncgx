<?php
/** Real WordPress producer integration; public export requires explicit approval. */
if (!defined('ABSPATH') || !class_exists('\NCG\PublicDelivery')) WP_CLI::error('Plugin required');
use NCG\SnapshotEngine as Engine;
use NCG\PublicDelivery as Delivery;
function ncg_pub_assert($ok,$message) {
    if (!$ok) throw new RuntimeException($message);
    WP_CLI::log('PASS: '.$message);
}
$id=0;$other=0;
try {
    wp_set_current_user(get_user_by('login','admin')->ID);
    update_option(Engine::ENABLED,1,false);
    $id=wp_insert_post(['post_title'=>'Approved public article','post_content'=>'Public text',
        'post_status'=>'publish'],true);
    $other=wp_insert_post(['post_title'=>'Not approved','post_content'=>'Unapproved text',
        'post_status'=>'publish'],true);
    ncg_pub_assert(!is_wp_error($id)&&$id>0&&!is_wp_error($other)&&$other>0,'fixture posts');
    Delivery::release();
    add_filter('ncg_snapshot_public_payload',static function($payload,$post) use($id) {
        return (int)$post->ID===$id?['title'=>$post->post_title,'content'=>$post->post_content]:null;
    },10,2);
    ncg_pub_assert(Delivery::refresh(),'refresh public bundle');
    $bundle=Delivery::configured();
    $articles=$bundle->read()['data']['articles'];
    ncg_pub_assert(array_column($articles,'id')===[$id],'only explicitly approved post exported');
    wp_update_post(['ID'=>$id,'post_content'=>'Corrected']);
    ncg_pub_assert($bundle->read()===null,'correction revokes before refresh');
    Delivery::release();
    ncg_pub_assert(Delivery::refresh() && $bundle->read()['data']['articles'][0]['content']==='Corrected','correction rebuilt');
    wp_update_post(['ID'=>$id,'post_password'=>'secret']);
    ncg_pub_assert($bundle->read()===null,'password change revokes bundle');
    Delivery::release();
    ncg_pub_assert(Delivery::refresh() && $bundle->read()['data']['articles']===[],'password excluded after refresh');
    wp_update_post(['ID'=>$id,'post_password'=>'','post_status'=>'publish']);
    Delivery::release();
    ncg_pub_assert(Delivery::refresh(),'republish refresh');
    wp_delete_post($id,true);
    $id=0;
    ncg_pub_assert($bundle->read()===null,'delete revokes bundle');
    Delivery::release();
} finally {
    if (is_int($id)&&$id>0) wp_delete_post($id,true);
    if (is_int($other)&&$other>0) wp_delete_post($other,true);
    Delivery::release();
    Engine::deactivate();
    delete_option(Engine::ENABLED);
    delete_option(Engine::REVISION);
    delete_option(Engine::APPLIED);
}
WP_CLI::success('Public snapshot producer integration passed');
