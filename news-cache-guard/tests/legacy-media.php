<?php
declare(strict_types=1);
define('ABSPATH', __DIR__.'/');
require_once __DIR__.'/../includes/class-ncg-legacy-media.php';
use NCG\LegacyMedia;
$host='civicmirror-bucket.s3.ap-south-1.amazonaws.com';
$rule=LegacyMedia::apache_rule($host);
if (!$rule || strpos($rule,'https://'.$host.'/full/$1 [R=302,L,NE,QSD]')===false) exit(1);
preg_match('/RewriteRule (\S+) /',$rule,$parts);
$uuid='d7a6baf3-9882-4a01-ba55-5a7105e05806.png';
foreach (['https:/','https://'] as $prefix) {
    if (!preg_match('~'.$parts[1].'~','wp-content/uploads/'.$prefix.$host.'/full/'.$uuid)) exit(2);
}
foreach (['wp-content/uploads/2026/12/'.$uuid,'wp-content/uploads/https://evil.example/full/'.$uuid,'wp-content/uploads/https://'.$host.'/full/evil.php','wp-content/uploads/https://'.$host.'/full/../'.$uuid] as $path) {
    if (preg_match('~'.$parts[1].'~',$path)) exit(3);
}
foreach (["https://example.com","example.com/path","example.com\nRewriteRule","127.0.0.1","*.example.com","example.com:80"] as $bad) {
    if (LegacyMedia::apache_rule($bad)!=='') exit(4);
}
$base='https://news.example.com/wp-content/uploads';
foreach (['https:/','https://'] as $prefix) {
    $url=$base.'/'.$prefix.$host.'/full/'.$uuid;
    if (LegacyMedia::repair_url($url,$host,$base)!=='https://'.$host.'/full/'.$uuid) exit(5);
}
foreach ([$base.'/2026/12/'.$uuid,$base.'/https://evil.example/full/'.$uuid,
    $base.'/https://'.$host.'/full/'.$uuid.'?private=1',
    $base.'-other/https://'.$host.'/full/'.$uuid,
    $base.'/https://'.$host.'/full/../'.$uuid] as $url) {
    if (LegacyMedia::repair_url($url,$host,$base)!==$url) exit(6);
}
echo "PASS: strict legacy media redirect generation and output correction\n";
