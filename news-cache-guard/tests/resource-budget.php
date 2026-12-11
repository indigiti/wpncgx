<?php
declare(strict_types=1);
define('ABSPATH',__DIR__);
require __DIR__.'/../includes/class-ncg-resource-budget.php';
use NCG\ResourceBudget as Budget;
function budget_check($ok,$msg) {if (!$ok) throw new RuntimeException($msg);echo "PASS: $msg\n";}
budget_check(Budget::limit_bytes('128M')===134217728,'PHP shorthand limit');
budget_check(Budget::limit_bytes('-1')===-1,'unlimited limit');
budget_check(Budget::limit_bytes('invalid')===0,'unknown limit fails closed');
$b=new Budget(10,16,2,'-1');
budget_check($b->allows(),'first item');$b->completed();
budget_check($b->allows(),'second item');$b->completed();
budget_check(!$b->allows(),'item limit');
$b=new Budget(10,16,2,'1M');budget_check(!$b->allows(),'headroom');
$b=new Budget(10,8,2,'-1');$mem=str_repeat('a',9*1048576);
budget_check(!$b->allows(),'allocation budget');unset($mem);
