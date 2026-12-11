<?php
if (!defined('ABSPATH')) exit;
use NCG\AutoloadPolicy as Policy;
if (!Policy::supported()) WP_CLI::error('Modern WordPress autoload API required in CI');
global $wpdb;
$original=get_option(Policy::TARGET,null);
$flag=$wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name=%s",Policy::TARGET));
try {
    wp_set_current_user(get_user_by('login','admin')->ID);
    update_option(Policy::TARGET,['fixture'=>'retain'],true);
    wp_set_option_autoload(Policy::TARGET,true);
    wp_set_current_user(0);
    if (Policy::disable()) WP_CLI::error('Unauthorised mutation');
    wp_set_current_user(get_user_by('login','admin')->ID);
    if (!Policy::disable()||get_option(Policy::TARGET)!==['fixture'=>'retain']) WP_CLI::error('Exclude failed or value changed');
    if (!Policy::restore()||get_option(Policy::TARGET)!==['fixture'=>'retain']) WP_CLI::error('Rollback failed or value changed');
} finally {
    delete_option(Policy::BACKUP);
    if ($flag===null) delete_option(Policy::TARGET);
    else {update_option(Policy::TARGET,$original);wp_set_option_autoload(Policy::TARGET,in_array($flag,wp_autoload_values_to_autoload(),true));}
}
WP_CLI::success('Plugin-owned autoload exclusion and rollback verified');
