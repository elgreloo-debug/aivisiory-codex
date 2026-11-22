<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;
$n=0;function cc(bool $b):void{global $n;if(!$b)throw new RuntimeException('assertion '.$n);$n++;}
$base=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50]]];
$c=['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED'];
foreach(['en','ru','uk','ua'] as $lang){$r=E::run('decline_detection',$base+['content_context'=>$c],7,$lang);cc($r['detail']['content_context']===$c);cc($r['detail']['alerts'][0]['change_percent']==-50);cc(E::version('decline_detection',$base+['content_context'=>$c])==='decline-content-exact-percent-20261122');}
$bad=[];foreach(array_keys($c) as $key){$v=$c;unset($v[$key]);$bad[]=$base+['content_context'=>$v];}
foreach(['page_url'=>'javascript:alert(1)','metric'=>'revenue','unit'=>'USD','timezone'=>'nonsense','period'=>'week','complete'=>false,'source'=>'PROVIDER_VERIFIED'] as $k=>$v)$bad[]=$base+['content_context'=>array_replace($c,[$k=>$v])];
$gap=$base;$gap['history'][1]['date']='2026-01-03';$bad[]=$gap+['content_context'=>$c];$fraction=$base;$fraction['history'][1]['value']=49.5;$bad[]=$fraction+['content_context'=>$c];$bad[]=$base+['content_context'=>null];
foreach($bad as $input){try{E::run('decline_detection',$input,7);throw new LogicException('invalid accepted');}catch(InvalidArgumentException $e){cc(in_array($e->getMessage(),['INVALID_HISTORY','INVALID_CONTENT_CONTEXT','INVALID_SOURCE_TIMEZONE'],true));}}
cc(!array_key_exists('content_context',E::run('decline_detection',$base,7)['detail']));
echo json_encode(['status'=>'PASS','checks'=>$n]).PHP_EOL;
