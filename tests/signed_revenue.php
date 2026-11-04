<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor as E;
$n=0;
foreach([['USD','-1.25',-125],['JPY','-7',-7],['KWD','-1.234',-1234],['USD','-0.00',0]] as [$currency,$money,$minor]){
 $csv="Date,Page,Session default channel group,Sessions,Key events,Total revenue,Currency\n20261020,https://example.org/a,Organic Search,2,1,$money,$currency\n";$r=E::run('ga4',['_csv'=>$csv],1);if($r['metrics']['revenue_cents']!==$minor)throw new RuntimeException('exact signed CSV '.$currency);$n++;
 $data=['start'=>'2026-10-20','end'=>'2026-10-20','currency'=>$currency,'rows'=>[['date'=>'2026-10-20','url'=>'https://example.org/a','channel'=>'Organic Search','sessions'=>2,'conversions'=>1,'revenue_cents'=>$minor]]];if(E::run('ga4',$data,1)['metrics']['revenue_cents']!==$minor)throw new RuntimeException('signed canonical '.$currency);$n++;
}
$data=['start'=>'2026-10-01','end'=>'2026-10-31','currency'=>'USD','rows'=>[['date'=>'2026-10-20','url'=>'https://example.org/a','channel'=>'organic','sessions'=>2,'conversions'=>1,'revenue_cents'=>125],['date'=>'2026-10-20','url'=>'https://example.org/b','channel'=>'organic','sessions'=>0,'conversions'=>0,'revenue_cents'=>-150]]];$r=E::run('ga4',$data,1);if($r['metrics']['revenue_cents']!==-25||$r['metrics']['sessions']!==2||$r['metrics']['conversions']!==1||$r['metrics']['conversion_rate']!==null)throw new RuntimeException('net adjustment preserves other metrics');$n++;
foreach(['sessions','conversions','converted_sessions'] as $key){$bad=$data;$bad['rows'][0][$key]=-1;try{E::run('ga4',$bad,1);throw new LogicException('negative count accepted '.$key);}catch(InvalidArgumentException $e){$n++;}}
foreach(['-1.001','-1e2','--1.00','-NaN','-01.00'] as $money){$csv="Date,Page,Session default channel group,Sessions,Key events,Total revenue,Currency\n20261020,https://example.org/a,Organic,1,0,$money,USD\n";try{E::run('ga4',['_csv'=>$csv],1);throw new LogicException('invalid signed money accepted');}catch(InvalidArgumentException $e){$n++;}}
$native=['provider'=>'google_ga4','period'=>['start'=>'2026-10-01','end'=>'2026-10-31'],'request_context'=>['property'=>'properties/123','timezone'=>'UTC','sampled'=>false,'complete'=>true],'response'=>['metadata'=>['currencyCode'=>'KWD'],'dimensionHeaders'=>[['name'=>'date'],['name'=>'pageLocation'],['name'=>'sessionDefaultChannelGroup']],'metricHeaders'=>[['name'=>'sessions'],['name'=>'keyEvents'],['name'=>'totalRevenue']],'rows'=>[['dimensionValues'=>[['value'=>'20261020'],['value'=>'https://example.org/a'],['value'=>'organic']],'metricValues'=>[['value'=>'2'],['value'=>'0.25'],['value'=>'-1.234']]]]]];
$r=E::run('ga4',$native,1);if($r['metrics']['revenue_cents']!==-1234||$r['metrics']['conversions']!==.25||$r['metrics']['conversion_rate']!==null)throw new RuntimeException('signed native revenue and fractional event count');$n++;
echo "PASS $n signed revenue/precision/counterexample checks\n";
