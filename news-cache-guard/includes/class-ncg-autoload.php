<?php
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;
spl_autoload_register(static function (string $class): void {
    static $map = [
        'ncg\\ip' => 'class-ncg-ip.php',
        'ncg\\counter' => 'class-ncg-counter.php',
        'ncg\\litespeed' => 'class-ncg-litespeed.php',
        'ncg\\htaccess' => 'class-ncg-htaccess.php',
        'ncg\\autoloadpolicy' => 'class-ncg-autoload-policy.php',
        'ncg\\resourcebudget' => 'class-ncg-resource-budget.php',
        'ncg\\admin' => 'class-ncg-admin.php',
        'ncg\\dashboard' => 'class-ncg-dashboard.php',
        'ncg\\editorialadmin' => 'class-ncg-editorial-admin.php',
        'ncg\\editorialhardening' => 'class-ncg-editorial-hardening.php',
        'ncg\\editorialworkflow' => 'class-ncg-editorial-workflow.php',
        'ncg\\snapshotstorage' => 'class-ncg-snapshot-storage.php',
        'ncg\\publicbundle' => 'class-ncg-public-bundle.php',
        'ncg\\cacheenvironment' => 'class-ncg-cache-environment.php',
        'ncg\\legacymedia' => 'class-ncg-legacy-media.php',
    ];
    $key = strtolower($class);
    if (isset($map[$key])) require_once __DIR__ . '/' . $map[$key];
});
