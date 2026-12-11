<?php
declare(strict_types=1);
define('ABSPATH', __DIR__.'/');
function plugin_dir_path($file) {return dirname($file).'/';}
function plugin_dir_url($file) {return 'https://example.invalid/plugin/';}
function plugin_basename($file) {return basename($file);}
function is_admin() {return false;}
function register_activation_hook($file,$callback) {}
function register_deactivation_hook($file,$callback) {}
function add_action($hook,$callback,$priority=10,$args=1) {}

$plugin=realpath($argv[1]??'');
if (!$plugin || !is_file($plugin)) throw new RuntimeException('Pass trusted plugin path');
$before=memory_get_usage(); $start=hrtime(true);
require $plugin;
$elapsed=hrtime(true)-$start;
$files=array_filter(get_included_files(),static function($path) use ($plugin) {
    return strpos($path,dirname($plugin).DIRECTORY_SEPARATOR)===0;
});
echo json_encode(['include_files'=>count($files),'allocated_bytes_delta'=>memory_get_usage()-$before,'peak_bytes'=>memory_get_peak_usage(),'elapsed_ns'=>$elapsed],JSON_THROW_ON_ERROR)."\n";
