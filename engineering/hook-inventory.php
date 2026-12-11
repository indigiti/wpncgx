<?php
// Literal first arguments only; dynamic hooks require source review.
declare(strict_types=1);
$root=realpath($argv[1]??'');
if (!$root || !is_dir($root)) throw new RuntimeException('Pass plugin directory');
$rows=[];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)) as $file) {
    $path=$file->getPathname(); $rel=substr($path,strlen($root)+1);
    if ($file->getExtension()!=='php' || preg_match('~^(tests|tools)/~',$rel)) continue;
    $tokens=array_values(array_filter(token_get_all(file_get_contents($path)),static function($t){return !is_array($t)||!in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true);}));
    foreach ($tokens as $i=>$t) {
        if (!is_array($t)||$t[0]!==T_STRING||!in_array(strtolower($t[1]),['add_action','add_filter','do_action','apply_filters','register_rest_route','wp_schedule_event','wp_schedule_single_event'],true)) continue;
        if (($tokens[$i+1]??null)!=='(') continue;
        $prev=$tokens[$i-1]??null;
        if (is_array($prev)&&in_array($prev[0],[T_FUNCTION,T_OBJECT_OPERATOR,T_DOUBLE_COLON],true)) continue;
        $arg=$tokens[$i+2]??null;
        $literal=is_array($arg)&&$arg[0]===T_CONSTANT_ENCAPSED_STRING&&in_array($tokens[$i+3]??null,[',',')'],true);
        $rows[]=['file'=>$rel,'line'=>$t[2],'operation'=>$t[1],'literal_first_arg'=>$literal?substr($arg[1],1,-1):null];
    }
}
usort($rows,static function($a,$b){return [$a['file'],$a['line']]<=>[$b['file'],$b['line']];});
echo json_encode(['scope'=>'lexical candidates; null means dynamic or unresolved','rows'=>$rows],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
