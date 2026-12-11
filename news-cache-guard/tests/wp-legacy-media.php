<?php
if (!defined('ABSPATH')||!class_exists('\NCG\LegacyMedia')) WP_CLI::error('Plugin missing.');
$previous=\NCG\Settings::get_all();
$host='civicmirror-bucket.s3.ap-south-1.amazonaws.com';
$filename='d7a6baf3-9882-4a01-ba55-5a7105e05806.png';
$base=wp_get_upload_dir()['baseurl'];
$bad=rtrim($base,'/').'/https://'.$host.'/full/'.$filename;
$good='https://'.$host.'/full/'.$filename;
if (\NCG\LegacyMedia::attachment_url($bad)!==$bad) WP_CLI::error('Default correction must be OFF.');
try {
    $settings=$previous;
    $settings['legacy_media_host']=$host;
    update_option(\NCG\Settings::OPTION,\NCG\Settings::sanitize($settings),false);
    \NCG\LegacyMedia::boot();
    if (apply_filters('wp_get_attachment_url',$bad)!==$good) WP_CLI::error('Attachment URL not corrected.');
    $src=apply_filters('wp_get_attachment_image_src',[$bad,640,480,true]);
    if ($src!==[$good,640,480,true]) WP_CLI::error('Image dimensions changed.');
    $srcset=apply_filters('wp_calculate_image_srcset',[640=>['url'=>$bad,'descriptor'=>'w','value'=>640]]);
    if ($srcset[640]['url']!==$good) WP_CLI::error('Responsive URL not corrected.');
    $ordinary=$base.'/2026/12/'.$filename;
    if (apply_filters('wp_get_attachment_url',$ordinary)!==$ordinary) WP_CLI::error('Ordinary media changed.');
} finally {
    update_option(\NCG\Settings::OPTION,\NCG\Settings::sanitize($previous),false);
}
WP_CLI::success('Legacy media filters correct only approved matching URLs; settings restored.');
