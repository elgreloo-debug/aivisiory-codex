<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;
$n=0;function cq(bool $b):void{global $n;if(!$b)throw new RuntimeException('quality '.$n);$n++;}
$d=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>50]],'content_context'=>['page_url'=>'https://example.com/article','metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED']];
foreach(['en','ru','uk','ua'] as $lang){
 foreach([['complete'=>false],['complete'=>null],['complete'=>'true'],['timezone'=>'Europe/Kyiv'],['timezone'=>null],false] as $bad){try{E::run('decline_detection',$d+['_source_context'=>$bad],7,$lang);throw new LogicException('conflict accepted');}catch(InvalidArgumentException $e){cq(in_array($e->getMessage(),['INVALID_SOURCE_CONTEXT','INVALID_SOURCE_TIMEZONE'],true));}}
 foreach([[],['complete'=>true,'timezone'=>'UTC','sampled'=>false]] as $source){$r=E::run('decline_detection',$d+['_source_context'=>$source],7,$lang);cq(count($r['recommendations'])===1);cq($r['detail']['content_context']===$d['content_context']);}
 $r=E::run('decline_detection',$d+['_source_context'=>['sampled'=>true]],7,$lang);cq($r['recommendations']===[]);cq(count($r['detail']['alerts'])===1);cq($r['detail']['data_quality']['independently_verified']===false);
}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Conflicting completeness/timezone rejected,sampled advice suppressed,absence not provider verification']).PHP_EOL;
