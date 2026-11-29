<?php
declare(strict_types=1);
define('ABSPATH',__DIR__.'/');
require __DIR__.'/../includes/class-ncg-visual-metrics.php';
use NCG\VisualMetrics as M;
function vm_assert(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);echo "PASS: $message\n";}
$v=M::normalize(['origin_requests'=>0,'blocked_429'=>-1,'snapshot_bytes'=>2.1234,
    'secret'=>'no','snapshot_slots'=>INF,'bot_enabled'=>2,'cpu_percent'=>42,'redis_ops'=>123,
    'db_probe_ms'=>5,'blocked_403'=>'123']);
vm_assert($v['blocked_429']===null&&$v['snapshot_slots']===null&&$v['bot_enabled']===null,'invalid plugin samples rejected');
vm_assert($v['origin_requests']===0.0&&$v['snapshot_bytes']===2.123,'real zero and precision preserved');
vm_assert(!array_key_exists('secret',$v)&&!array_key_exists('cpu_percent',$v)&&
    !array_key_exists('redis_ops',$v)&&!array_key_exists('db_probe_ms',$v)&&$v['blocked_403']===null,'host fields removed and strings rejected');
vm_assert(\NCG\VisualSource::isolated(static function(): array {throw new RuntimeException('source failure');})===[],'failed source isolated');
vm_assert(\NCG\VisualSource::isolated(static function(): array {return ['origin_requests'=>5];})===['origin_requests'=>5],'healthy adapter unaffected');
$h=[];$t=1704067200;
for($i=0;$i<700;$i++)$h=M::append($h,['time'=>$t+$i*900,'values'=>[]]);
vm_assert(count($h)===672,'bounded history');
vm_assert(M::append($h,['time'=>$t+699*900+1,'values'=>[]])===$h,'one sample per bucket');
$a=['time'=>$t,'values'=>['origin_requests'=>5]];
$b=['time'=>$t+900,'values'=>['origin_requests'=>8]];
vm_assert(M::delta($a,$b,'origin_requests')===3.0,'valid daily delta');
$b['values']['origin_requests']=1;
vm_assert(M::delta($a,$b,'origin_requests')===null,'counter reset missing');
$b['time']=$t+86400;$b['values']['origin_requests']=8;
vm_assert(M::delta($a,$b,'origin_requests')===null,'UTC day boundary missing');
$js=file_get_contents(__DIR__.'/../assets/visual-intelligence.js');
$css=file_get_contents(__DIR__.'/../assets/visual-intelligence.css');
vm_assert(strpos($js,'document.hidden')!==false&&strpos($js,'60000')!==false,'visibility and refresh budget');
vm_assert(strpos($js,'innerHTML')===false&&strpos($js,'textContent')!==false,'safe DOM text rendering');
vm_assert(strpos($css,'prefers-color-scheme')!==false&&strpos($css,'max-width:782px')!==false,'responsive theme rules');
vm_assert(strpos($js,'CPU utilization')===false&&strpos($js,'Redis throughput')===false&&strpos($js,'Database probe latency')===false,'server widgets excluded');
$source=file_get_contents(__DIR__.'/../includes/class-ncg-visual-source.php');
$access=file_get_contents(__DIR__.'/../includes/class-ncg-visual-access.php');
vm_assert(strpos($source,'/proc/')===false&&strpos($source,'SELECT 1')===false&&strpos($source,'new \\Redis')===false,'no host or global database collection');
vm_assert(strpos($access,'visual-host-metrics')===false,'removed host ingestion route');
foreach (['guard','purger','worker-guard','editorial','post-history','snapshot-engine','public-delivery'] as $module) {
    $code=file_get_contents(__DIR__.'/../includes/class-ncg-'.$module.'.php');
    vm_assert(strpos($code,'VisualMetrics::')===false&&strpos($code,'VisualHistory::')===false,'operational module independent of dashboard: '.$module);
}
