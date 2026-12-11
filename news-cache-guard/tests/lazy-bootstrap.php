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

require __DIR__.'/../news-cache-guard.php';
$names = ['Admin', 'Dashboard', 'EditorialAdmin', 'EditorialHardening', 'EditorialWorkflow', 'SnapshotStorage', 'PublicBundle', 'CacheEnvironment', 'IP', 'Counter', 'LiteSpeed', 'Htaccess', 'ResourceBudget', 'AutoloadPolicy'];
foreach ($names as $name) {
    $class='NCG\\'.$name;
    if (class_exists($class,false)) throw new RuntimeException('Eager load: '.$class);
}
foreach ($names as $name) {
    $class='NCG\\'.$name;
    if (!class_exists(strtolower($class))) throw new RuntimeException('Missing lazy class: '.$class);
}
if (class_exists('NCG\\NotARealClass')) throw new RuntimeException('Unknown class resolved');
echo "Lazy bootstrap and case-insensitive allowlist passed.\n";
