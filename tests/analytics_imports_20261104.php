<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$n=0;$ledger=[];
function importCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$period=['start'=>'2026-10-01','end'=>'2026-10-31'];
$g=['provider'=>'google_gsc','period'=>$period,'request_context'=>['property'=>'sc-domain:example.org','timezone'=>'Europe/Kyiv','dimensions'=>['page','date','query','device','country'],'sampled'=>false,'complete'=>true],'response'=>['rowCount'=>2,'rows'=>[
 ['keys'=>['https://example.org/a','2026-10-01','audit','mobile','UA'],'clicks'=>2,'impressions'=>20,'position'=>2],
 ['keys'=>['https://example.org/a','2026-10-31','audit','mobile','UA'],'clicks'=>6,'impressions'=>60,'position'=>5]]]];
$ga=['provider'=>'google_ga4','period'=>$period,'request_context'=>['property'=>'properties/123','timezone'=>'Europe/Kyiv','sampled'=>false,'complete'=>true],'response'=>['rowCount'=>2,'metadata'=>['currencyCode'=>'USD','timeZone'=>'Europe/Kyiv'],'dimensionHeaders'=>[['name'=>'sessionDefaultChannelGroup'],['name'=>'date'],['name'=>'pageLocation']],'metricHeaders'=>[['name'=>'totalRevenue'],['name'=>'keyEvents'],['name'=>'sessionsWithKeyEvents'],['name'=>'sessions']],'rows'=>[
 ['dimensionValues'=>[['value'=>'organic'],['value'=>'20261001'],['value'=>'https://example.org/a']],'metricValues'=>[['value'=>'10.00'],['value'=>'0.25'],['value'=>'2'],['value'=>'20']]],
 ['dimensionValues'=>[['value'=>'direct'],['value'=>'20261031'],['value'=>'https://example.org/a']],'metricValues'=>[['value'=>'-1.25'],['value'=>'1.125'],['value'=>'3'],['value'=>'30']]]]]];
$gCsv="Date;Query;Page;Device;Country;Clicks;Impressions;Position\n2026-10-01;audit;https://example.org/a;mobile;UA;2;20;2\n2026-10-31;audit;https://example.org/a;mobile;UA;6;60;5\n";
$gaCsv="Date,Page,Channel,Sessions,Converted sessions,Key events,Total revenue,Currency\n20261001,https://example.org/a,organic,20,2,0.25,10.00,USD\n20261031,https://example.org/a,direct,30,3,1.125,-1.25,USD\n";
$gExpected=['clicks'=>8,'impressions'=>80,'ctr'=>.1,'position'=>4.25];$gaExpected=['sessions'=>50,'converted_sessions'=>5,'conversions'=>1.375,'conversion_rate'=>.1,'revenue_cents'=>875];
$cases=['gsc_native'=>['gsc',$g,$gExpected],'gsc_csv'=>['gsc',['_csv'=>$gCsv,'_csv_context'=>['period'=>$period]],$gExpected],'ga4_native'=>['ga4',$ga,$gaExpected],'ga4_csv'=>['ga4',['_csv'=>$gaCsv,'_csv_context'=>['period'=>$period]],$gaExpected]];
foreach($cases as $name=>[$service,$input,$expected]){
 foreach(['en','ru','uk'] as $lang){$r=Executor::run($service,$input,8,$lang);importCheck($r['metrics']===$expected,$name.' independent sums');importCheck($r['source']==='USER_IMPORTED'&&$r['input_provenance']['independently_verified']===false,$name.' import not authentication');foreach($r['metric_provenance'] as $metric)importCheck($metric['period']['start']==='2026-10-01'&&$metric['period']['end']==='2026-10-31',$name.' period');$saved=['id'=>616,'created_at'=>'2026-11-04 12:00:00','result'=>$r];importCheck(str_contains(View::render($saved,$lang),'2026-10-01 - 2026-10-31'),$name.' HTML');file_put_contents(__DIR__.'/../verification/analytics-imports-2026-11-04/pdf/'.$name.'-'.$lang.'.pdf',Pdf::render($saved,$lang));}
 $ledger[$name]='PASS';
}
foreach(['JPY'=>'7','KWD'=>'1.234'] as $currency=>$money){$input=$ga;$input['response']['rowCount']=1;$input['response']['rows']=[$ga['response']['rows'][0]];$input['response']['metadata']['currencyCode']=$currency;$input['response']['rows'][0]['metricValues'][0]['value']=$money;$r=Executor::run('ga4',$input,8);importCheck($r['metrics']['revenue_cents']===($currency==='JPY'?7:1234),'native currency minor units');}
foreach(['samplingMetadatas'=>[['samplesReadCount'=>'10','samplingSpaceSize'=>'100']],'subjectToThresholding'=>true,'dataLossFromOtherRow'=>true] as $flag=>$value){$input=$ga;$input['response']['metadata'][$flag]=$value;$r=Executor::run('ga4',$input,8);$ctx=$r['metric_provenance']['sessions']['sample_scope']['source_context'];importCheck(($flag==='samplingMetadatas'?$ctx['sampled']===true:$ctx['complete']===false),'metadata downgrades declaration');}
foreach([['gsc',$g,'startRow',1],['ga4',$ga,'offset','1']] as [$service,$input,$field,$value]){$input['request_context'][$field]=$value;$r=Executor::run($service,$input,8);importCheck($r['metric_provenance'][$service==='gsc'?'clicks':'sessions']['sample_scope']['source_context']['complete']===false,'offset incomplete');}
foreach([['gsc',$g],['ga4',$ga]] as [$service,$input]){
 $input['response']['rowCount']=3;$r=Executor::run($service,$input,8);importCheck($r['metric_provenance'][$service==='gsc'?'clicks':'sessions']['sample_scope']['source_context']['complete']===false,'missing rows incomplete');
 $input['response']['rowCount']=1;try{Executor::run($service,$input,8);throw new LogicException('ROW_COUNT_CONTRADICTION_ACCEPTED');}catch(InvalidArgumentException $e){importCheck($e->getMessage()==='NATIVE_ROW_COUNT_MISMATCH','contradictory total rejected');}
}
// 2^64 would wrap to zero if cast before validating the source count.
$input=$g;$input['response']['rows'][0]['clicks']=18446744073709551616.0;
try{Executor::run('gsc',$input,8);throw new LogicException('NATIVE_COUNT_WRAPPED');}catch(InvalidArgumentException $e){importCheck($e->getMessage()==='INVALID_NATIVE_INTEGER','native count checked before cast');}
$bad=$ga;$bad['response']['metadata']['timeZone']='UTC';try{Executor::run('ga4',$bad,8);throw new LogicException('ZONE_MISMATCH');}catch(InvalidArgumentException $e){importCheck($e->getMessage()==='NATIVE_TIMEZONE_MISMATCH','timezone conflict');}
file_put_contents(__DIR__.'/../verification/analytics-imports-2026-11-04/targeted.json',json_encode(['status'=>'PASS','assertions'=>$n,'cases'=>$ledger,'scope'=>'Supplied CSV/native JSON mapping only; no provider authentication or full acceptance'],JSON_PRETTY_PRINT));
echo "PASS $n analytics import assertions\n";
