<?php
declare(strict_types=1);
define('ABSPATH',__DIR__.'/');
define('NCG_SNAPSHOT_DIR',sys_get_temp_dir().'/ncg-test-'.bin2hex(random_bytes(8)));
function get_current_blog_id() { return $GLOBALS['blog'] ?? 1; }
require __DIR__.'/../includes/class-ncg-snapshot-storage.php';
function snap_assert(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS: $message\n";
}
mkdir(NCG_SNAPSHOT_DIR,0700);
try {
    $s=\NCG\SnapshotStorage::configured();
    snap_assert($s!==null,'private directory');
    snap_assert($s->read('a','r',30)===null,'cold miss');
    snap_assert($s->write('a','r',['title'=>'Pune मराठी']),'atomic write');
    snap_assert($s->read('a','r',30)===['title'=>'Pune मराठी'],'unicode roundtrip');
    snap_assert($s->read('a','other',30)===null,'revision mismatch');
    snap_assert($s->read('a','r',0)===null,'expiry');
    snap_assert(!$s->write('a','r',['huge'=>str_repeat('a',524289)]),'size limit');
    $site=glob(NCG_SNAPSHOT_DIR.'/*',GLOB_ONLYDIR)[0];
    $path=$site.'/'.substr(hash('sha256','a'),0,2).'.json';
    file_put_contents($path,'{broken');
    snap_assert($s->read('a','r',30)===null,'corruption miss');
    snap_assert($s->write('a','r',['ok'=>true]),'regenerate corrupt record');
    snap_assert($s->write_if_missing('a','r',['ok'=>true],30),'identical regeneration coalesced');
    $raw=file_get_contents($path);
    snap_assert($s->write_if_missing('a','r',['ok'=>true],30) && file_get_contents($path)===$raw,'identical record unchanged');
    snap_assert($s->write_if_missing('a','r',['ok'=>false],30) && $s->read('a','r',30)===['ok'=>false],'same revision changed data replaced');
    $fp=fopen($site.'/lock','c');
    flock($fp,LOCK_EX);
    snap_assert(!$s->write('a','r',[]),'contention returns miss instead of blocking');
    snap_assert(!$s->write_if_missing('a','r',[],30),'coalescing lock never blocks');
    fclose($fp);
    $GLOBALS['blog']=2;
    $other=\NCG\SnapshotStorage::configured();
    snap_assert($other!==null && $other->read('a','r',30)===null,'site isolation');
    $GLOBALS['blog']=1;
    snap_assert($s->remove('a') && $s->read('a','r',30)===null,'remove');
    for ($i=0;$i<300;$i++) {
        if (!$s->write('key'.$i,'r',[$i])) throw new RuntimeException('write failed');
    }
    snap_assert($s->diagnostics()['records']<=256,'bounded slots');
    snap_assert($s->clear() && $s->diagnostics()['records']===0,'clear');
    chmod(NCG_SNAPSHOT_DIR,0755);
    snap_assert(\NCG\SnapshotStorage::configured()===null,'public permissions rejected');
    chmod(NCG_SNAPSHOT_DIR,0700);
} finally {
    foreach (glob(NCG_SNAPSHOT_DIR.'/*',GLOB_ONLYDIR) as $dir) {
        foreach (glob($dir.'/*') as $file) unlink($file);
        rmdir($dir);
    }
    rmdir(NCG_SNAPSHOT_DIR);
}
