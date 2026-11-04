<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/MetricText.php';
use AIVisiory\Services\LocalAdditionalProcessors as P;
use AIVisiory\ServiceWorkbench\{Executor,MetricText};
$n=0;
function expectBoundary(bool $value):void {global $n;if(!$value)throw new RuntimeException('ASSERTION_'.($n+1));$n++;}
$base=['gsc'=>['clicks'=>20,'impressions'=>100],'ga4'=>['sessions'=>100,'conversions'=>150,'converted_sessions'=>8]];
$r=P::run('conversion_opportunities',$base)['result'];
expectBoundary($r['metrics']['conversion_rate_percent']===150.0);
expectBoundary($r['metrics']['converted_session_rate_interval']['lower_percent']===4.11);
expectBoundary(!isset($r['period']));
$period=['start'=>'2026-10-01','end'=>'2026-10-31'];
foreach(['root','both','one'] as $mode){$input=$base;if($mode==='root')$input+=$period;else {$input['gsc']['period']=$period;if($mode==='both')$input['ga4']['period']=$period;}
 $r=P::run('conversion_opportunities',$input)['result'];expectBoundary(isset($r['period'])===($mode!=='one'));
 if($mode!=='one')expectBoundary($r['period']['start']==='2026-10-01');
}
foreach([['gsc','clicks',0.5,'INVALID_COUNT_METRIC'],['gsc','impressions',1000000000001,'INVALID_COUNT_METRIC'],['ga4','sessions',100.5,'INVALID_COUNT_METRIC'],['ga4','conversions',0.0000001,'ATTRIBUTION_PRECISION_LOSS']] as [$source,$key,$value,$error]){$input=$base;$input[$source][$key]=$value;try{P::run('conversion_opportunities',$input);throw new RuntimeException('ACCEPTED_INVALID');}catch(InvalidArgumentException $e){expectBoundary($e->getMessage()===$error);}}
$input=$base+$period;$input['gsc']['period']=['start'=>'2026-09-01','end'=>'2026-09-30'];try{P::run('conversion_opportunities',$input);throw new RuntimeException('ACCEPTED_MISMATCH');}catch(InvalidArgumentException $e){expectBoundary($e->getMessage()==='SOURCE_PERIOD_MISMATCH');}
$input=$base;$input['ga4']=['sessions'=>0,'conversions'=>1.25];$r=P::run('conversion_opportunities',$input)['result'];expectBoundary($r['metrics']['conversion_rate_percent']===null);expectBoundary($r['metrics']['converted_session_rate_interval']===null);
$input=$base;$input['ga4']=['sessions'=>200,'conversions'=>0.5];$r=P::run('conversion_opportunities',$input)['result'];expectBoundary($r['metrics']['conversion_rate_percent']===0.25);expectBoundary($r['flags'][0]['code']==='LOW_RECORDED_CONVERSION_RATE');
foreach(['en','ru','uk'] as $lang){$r=Executor::run('conversion_opportunities',$base+$period,8,$lang);expectBoundary($r['detail']['period']['end']==='2026-10-31');expectBoundary($r['metric_provenance']['conversion_rate_percent']['period']['start']==='2026-10-01');expectBoundary(str_contains(MetricText::labels($lang)['conversion_rate_percent'],'100'));}
echo "PASS $n conversion boundary assertions\n";
