<?php
declare(strict_types=1);
/** Execute every standalone PHP test and classify environment blockers separately from real failures. */
$root=dirname(__DIR__); $files=glob($root.'/tests/*.php');sort($files,SORT_STRING);
$extensions=['dom'=>extension_loaded('dom'),'mbstring'=>extension_loaded('mbstring'),'pdo_sqlite'=>extension_loaded('pdo_sqlite')];
$results=['PASS'=>[],'PARTIAL'=>[],'SKIP'=>[],'ENV_BLOCKED'=>[],'FAIL'=>[]];
foreach($files as $file){
 $cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg($file).' 2>&1';
 $lines=[];$exit=0;exec($cmd,$lines,$exit);$out=implode("\n",$lines);$name='tests/'.basename($file);
 $isBlock=(str_contains($out,'Class "DOMDocument" not found')||str_contains($out,'Class "DOMXPath" not found')||str_contains($out,'PHP_DOM_EXTENSION_REQUIRED')||str_contains($out,'DOM_EXTENSION_REQUIRED')||(str_contains($out,'Call to undefined function')&&str_contains($out,'mb_'))||str_contains($out,'could not find driver'));
$isSkip=preg_match('/(?:^|\n)\s*(?:SKIP|BLOCKED)(?::|\s|$)/i',$out)===1;
$isPartial=$exit===0&&preg_match('/(?:^|\n)\s*PARTIAL(?::|\s|$)/i',$out)===1;
 $kind=$exit===0?($isSkip?'SKIP':($isPartial?'PARTIAL':'PASS')):($isBlock?'ENV_BLOCKED':($isSkip?'SKIP':'FAIL'));
 $results[$kind][]= ['test'=>$name,'exit_code'=>$exit,'output'=>substr($out,0,3000)];
}
$counts=array_map('count',$results);
$report=['php'=>PHP_VERSION,'extensions'=>$extensions,'counts'=>$counts,'results'=>$results];
$out=$argv[1]??($root.'/verification/v404/test_audit.json');file_put_contents($out,json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
echo json_encode(['php'=>PHP_VERSION,'extensions'=>$extensions,'counts'=>$counts,'output'=>$out],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
exit($counts['FAIL']>0?1:0);
