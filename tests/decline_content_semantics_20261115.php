<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;
$fixtures=json_decode(file_get_contents(__DIR__.'/fixtures/decline_content_semantics_20261115.json'),true,64,JSON_THROW_ON_ERROR);$n=0;
function sem(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
foreach($fixtures['cases'] as $case)foreach(['en','ru','uk','ua'] as $lang){
 $context=['page_url'=>'https://example.com/article','metric'=>$case['metric'],'unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
 $history=[];foreach($case['values'] as $i=>$v)$history[]=['date'=>'2026-01-'.str_pad((string)($i+1),2,'0',STR_PAD_LEFT),'value'=>$v];
 $d=['history'=>$history,'content_context'=>$context,'_source_context'=>['sampled'=>$case['sampled']]];$r=E::run('decline_detection',$d,7,$lang);$name=$case['id'].' '.$lang;$alerts=$r['detail']['alerts'];
 sem(count($alerts)===count($case['expected_alert_indices']),$name.' count');
 foreach($case['expected_alert_indices'] as $j=>$index){sem($alerts[$j]['date']===$history[$index]['date'],$name.' date');sem($alerts[$j]['previous_date']===$history[$index-1]['date'],$name.' previous');sem($alerts[$j]['change_percent']==$case['expected_percent'][$j],$name.' percent');sem($alerts[$j]['content_context']===$context,$name.' metric identity');}
 sem(count($r['recommendations'])===$case['expected_recommendations'],$name.' recommendations');sem($r['detail']['data_quality']['independently_verified']===false,$name.' source unverified');
 foreach($r['recommendations'] as $rec){sem($rec['evidence']['observations']['content_context']===$context,$name.' evidence');sem(str_contains($rec['problem'],$context['page_url']),$name.' content advice');}
 $again=E::run('decline_detection',$d,7,$lang);sem($again['detail']===$r['detail'],$name.' repeat');
}
echo json_encode(['status'=>'PASS','checks'=>$n,'cases'=>count($fixtures['cases']),'locales'=>4,'scope'=>'Literal independent semantic oracles;synthetic declared data;not external-source/full/manual acceptance']).PHP_EOL;
