<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor;
$input=['start'=>'2026-10-01','end'=>'2026-10-07','rows'=>[['keyword'=>'SEO audit','volume'=>120,'difficulty'=>32,'intent'=>'informational']]];
foreach(['en','ru','uk'] as $lang){
 $r=Executor::run('keyword_recommendations',$input,7,$lang);
 assert($r['metrics']['keywords']===1);
 assert($r['detail']['keywords'][0]['keyword']==='SEO audit');
 assert($r['billing_status']==='NOT_BILLABLE'&&$r['billing']['charged_cents']===0);
 assert($r['metric_provenance']!==[]);
 assert($r['billing']['quote_endpoint']==='/aivisiory/api/job-billing');
}
$legacy=Executor::run('keyword_recommendations',['url'=>'https://example.org/a','topic'=>'SEO audit'],7);
assert($legacy['detail']['topic']==='SEO audit');
foreach([['rows'=>null],['rows'=>[['keyword'=>'x','volume'=>-1]]],['rows'=>array_merge($input['rows'],$input['rows'])]] as $bad){
 try{Executor::run('keyword_recommendations',array_replace($input,$bad),7);throw new RuntimeException('INVALID_IMPORT_ACCEPTED');}catch(InvalidArgumentException $e){}
}
$empty=Executor::run('keyword_recommendations',array_replace($input,['rows'=>[]]),7);
assert($empty['status']==='NEEDS_DATA');
echo "PASS imported and legacy keyword recommendations; invalid/duplicate/empty branches; EN/RU/UK; no billing\n";
