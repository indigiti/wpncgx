<?php
declare(strict_types=1);
require __DIR__.'/../includes/class-ncg-public-bundle.php';
function pub_assert(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS: $message\n";
}
$dir=sys_get_temp_dir().'/ncg-public-test-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
try {
    $bundle=\NCG\PublicBundle::open($dir);
    pub_assert($bundle!==null && $bundle->read()===null,'missing public bundle fails closed');
    $fp=$bundle->lock(true);
    pub_assert(is_resource($fp),'exclusive writer acquired');
    pub_assert($bundle->publish(['articles'=>[['id'=>1,'title'=>'Pune']]]),'publish bounded bundle');
    pub_assert($bundle->read()===null,'reader refuses active writer');
    fclose($fp);
    pub_assert($bundle->read()['data']['articles'][0]['id']===1,'read public bundle without WP');
    $cmd='NCG_PUBLIC_SITE_DIR='.escapeshellarg($dir).' REQUEST_METHOD=GET QUERY_STRING= '.
        escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../delivery/news.json.php');
    $decoded=json_decode((string)shell_exec($cmd),true);
    pub_assert(($decoded['data']['articles'][0]['id']??null)===1,'standalone endpoint without database');
    $fp=$bundle->lock(true);
    pub_assert($bundle->revoke(),'revoke');
    fclose($fp);
    pub_assert($bundle->read()===null,'revoked bundle inaccessible');
    pub_assert(json_decode((string)shell_exec($cmd),true)===['error'=>'snapshot_unavailable'],'standalone fails closed');
    $now=time()-121;
    file_put_contents($dir.'/public-bundle.json',json_encode(['schema'=>1,'generated'=>$now,'expires'=>$now+120,'data'=>[]]));
    pub_assert($bundle->read()===null,'expired lease rejected');
    file_put_contents($dir.'/public-bundle.json','{invalid');
    pub_assert($bundle->read()===null,'corrupt bundle rejected');
    chmod($dir,0755);
    pub_assert(\NCG\PublicBundle::open($dir)===null,'unsafe permissions rejected');
    chmod($dir,0700);
} finally {
    foreach (glob($dir.'/*') as $path) unlink($path);
    rmdir($dir);
}
