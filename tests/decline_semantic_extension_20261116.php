<?php
declare(strict_types=1);
// Keep timestamps and derived recommendation IDs fixed across a UTC second boundary.
namespace AIVisiory\ServiceWorkbench { function gmdate(string $format):string {return \gmdate($format,1795392000);} }
namespace {
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor;
$f=json_decode(file_get_contents(__DIR__.'/fixtures/decline_semantic_extension_20261116.json'),true,64,JSON_THROW_ON_ERROR);$n=0;
function extension(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
foreach($f['cases'] as $c)foreach(['clicks','impressions','sessions','page_views'] as $metric)foreach(['en','ru','ua'] as $lang){
 $context=['page_url'=>'https://example.com/semantic-extension','metric'=>$metric,'unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
 $history=[];foreach($c['dates'] as $i=>$date)$history[]=['date'=>$date,'value'=>$c['values'][$i]];
 $d=['history'=>$history,'content_context'=>$context];$r=Executor::run('decline_detection',$d,7,$lang);$name=$c['id'].'/'.$metric.'/'.$lang;
 extension(count($r['detail']['alerts'])===count($c['indices']),$name.'/count');
 extension(count($r['recommendations'])===count($c['indices']),$name.'/advice-count');
 extension($r['detail']['data_quality']['independently_verified']===false,$name.'/unverified');
 foreach($c['indices'] as $j=>$i){
  $a=$r['detail']['alerts'][$j];$rec=$r['recommendations'][$j];
  extension($a['date']===$c['dates'][$i]&&$a['previous_date']===$c['dates'][$i-1]&&$a['comparison_days']===1,$name.'/dates');
  extension(sprintf('%.0f',$a['previous'])===(string)$c['values'][$i-1]&&sprintf('%.0f',$a['current'])===(string)$c['values'][$i],$name.'/exact-counts');
  extension(abs($a['change_percent']-$c['percents'][$j])<0.000001,$name.'/percent');
  extension($rec['evidence']['observations']['content_context']===$context,$name.'/evidence-identity');
  extension(str_contains($rec['problem'],$context['page_url']),$name.'/advice-identity');
 }
 extension(Executor::run('decline_detection',$d,7,$lang)===$r,$name.'/deterministic');
}
echo json_encode(['status'=>'PASS','checks'=>$n,'cases'=>count($f['cases']),'metrics'=>4,'locales'=>3,'scope'=>'Additional independent semantic examples;not source authenticity/full semantic/manual acceptance']).PHP_EOL;

}
