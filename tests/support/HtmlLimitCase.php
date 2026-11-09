<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\{Executor,HtmlServiceInput};
$case=$argv[1]??'';$service=$argv[2]??'metadata';$prefix='<html><head><title>Atlas</title></head><body><h1>Atlas</h1>';$suffix='</body></html>';$expected=null;
if(in_array($case,['ascii-limit','unicode-limit','json-over'],true)){
 $base=$prefix.'<!-- -->'.$suffix;$budget=1048576-strlen(json_encode(['html'=>$base],JSON_THROW_ON_ERROR));
 $fill=$case==='unicode-limit'?str_repeat('А',intdiv($budget,6)).str_repeat('x',$budget%6):str_repeat('x',$budget);
 $html=$prefix.'<!-- '.$fill.'-->'.$suffix;
 if(strlen(json_encode(['html'=>$html],JSON_THROW_ON_ERROR))!==1048576)throw new RuntimeException('WRONG_EXACT_FIXTURE');
 if($case==='json-over'){$html.='x';$expected='INPUT_TOO_LARGE';}
}elseif(in_array($case,['delimiter-limit','delimiter-over'],true)){
 $p='<html><head><title>Atlas</title></head><body>';$html=$p.str_repeat('<b>x</b>',intdiv(HtmlServiceInput::MAX_MARKUP_DELIMITERS-substr_count($p.$suffix,'<'),2)).$suffix;
 if(substr_count($html,'<')!==HtmlServiceInput::MAX_MARKUP_DELIMITERS)throw new RuntimeException('WRONG_DELIMITER_FIXTURE');
 if($case==='delimiter-over'){$html.='<';$expected='HTML_COMPLEXITY_LIMIT';}
}elseif($case==='excessive-depth'){$html=$prefix.str_repeat('<div>',400).'x'.str_repeat('</div>',400).$suffix;$expected='HTML_COMPLEXITY_LIMIT';}
else throw new RuntimeException('UNKNOWN_CASE');
$start=microtime(true);$status='PASS';$error=null;$reportBytes=null;
try{$r=Executor::run($service,['html'=>$html],7,'en',['url'=>'https://example.org/a']);$reportBytes=strlen(json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));if($expected!==null||count($r['checks'])!==8)throw new RuntimeException('UNEXPECTED_SUCCESS');}
catch(InvalidArgumentException $e){$error=$e->getMessage();if($error!==$expected)$status='FAIL';}
$usage=getrusage();echo json_encode(['case'=>$case,'service'=>$service,'status'=>$status,'error'=>$error,'html_bytes'=>strlen($html),'json_bytes'=>strlen(json_encode(['html'=>$html],JSON_THROW_ON_ERROR)),'result_bytes'=>$reportBytes,'seconds'=>round(microtime(true)-$start,3),'php_peak_bytes'=>memory_get_peak_usage(true),'rss_kib'=>$usage['ru_maxrss']??null],JSON_THROW_ON_ERROR).PHP_EOL;
exit($status==='PASS'?0:1);
