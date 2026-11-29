<?php
declare(strict_types=1);
define('ABSPATH',__DIR__.'/');
require __DIR__.'/../includes/class-ncg-visual-metrics.php';
use NCG\VisualMetrics as M;
function vm_assert(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);echo "PASS: $message\n";}
$v=M::normalize(['cpu_percent'=>100.1,'ram_percent'=>0,'redis_ops'=>'123','db_probe_ms'=>2.1234,
    'secret'=>'no','disk_percent'=>INF,'redis_mib'=>-1]);
vm_assert($v['cpu_percent']===null&&$v['disk_percent']===null&&$v['redis_mib']===null,'invalid samples rejected');
vm_assert($v['ram_percent']===0.0&&$v['db_probe_ms']===2.123,'real zero and precision preserved');
vm_assert(!isset($v['secret'])&&$v['redis_ops']===null,'unknown keys and strings dropped');
$i=M::import(['cpu_percent'=>42,'origin_requests'=>999,'secret'=>'bad']);
vm_assert($i['cpu_percent']===42.0&&!array_key_exists('origin_requests',$i),'host cannot overwrite site counters');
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
