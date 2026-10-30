<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$g=new OfflineServiceGateway(__DIR__.'/../config/services.json');$n=0;
$check=static function(bool $ok)use(&$n):void{if(!$ok)throw new RuntimeException('ASSERTION_'.($n+1));$n++;};
$r=$g->executeLocal('action_plan',['findings'=>[['code'=>'ALT_MISSING','severity'=>'low'],['code'=>'NOINDEX','severity'=>'critical'],['code'=>'TITLE','severity'=>'high']]]);
$check($r['execution_kind']==='LOCAL_DATA_PROCESSOR');$check($r['result']['actions'][0]['finding_code']==='NOINDEX');$check($r['result']['actions'][1]['priority']==='P1');$check($r['result']['count']===3);
$r=$g->executeLocal('decline_detection',['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80],['date'=>'2026-01-03','value'=>70]]]);
$check(count($r['result']['alerts'])===1);$check($r['result']['alerts'][0]['change_percent']===-20.0);
$r=$g->executeLocal('post_fix_impact',['baseline'=>['gsc'=>['clicks'=>100,'impressions'=>1000],'ga4'=>['sessions'=>200,'conversions'=>10]],'gsc'=>['clicks'=>120,'impressions'=>1100],'ga4'=>['sessions'=>220,'conversions'=>0]]);
$check($r['result']['metrics']['gsc']['clicks']['percent_change']===20.0);$check($r['result']['metrics']['ga4']['conversions']['percent_change']===-100.0);$check($r['result']['attribution']==='NOT_ESTABLISHED');
$invalid=[['action_plan',['findings'=>[['code'=>'X','severity'=>'bad']]]],['action_plan',['findings'=>[['code'=>'X','severity'=>'high'],['code'=>'<script>','severity'=>'low']]]],['decline_detection',['history'=>[['date'=>'2026-01-02','value'=>10],['date'=>'2026-01-01','value'=>20]]]],['decline_detection',['history'=>[['date'=>'2026-02-30','value'=>10],['date'=>'2026-03-01','value'=>20]]]],['decline_detection',['history'=>[['date'=>'2026-01-01','value'=>10],['date'=>'2026-01-02','value'=>-2]]]],['post_fix_impact',['baseline'=>[],'gsc'=>[],'ga4'=>[]]],['post_fix_impact',['baseline'=>['gsc'=>['clicks'=>1,'impressions'=>1],'ga4'=>['sessions'=>1,'conversions'=>1]],'gsc'=>['clicks'=>'1','impressions'=>1],'ga4'=>['sessions'=>1,'conversions'=>1]]]];
foreach($invalid as [$service,$input]){try{$g->executeLocal($service,$input);throw new RuntimeException('INVALID_ACCEPTED_'.$service);}catch(InvalidArgumentException $e){$check(true);}}
echo 'PASS '.$n.' local data assertions'.PHP_EOL;
