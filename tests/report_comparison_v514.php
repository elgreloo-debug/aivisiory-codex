<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/ReportComparison.php';
use AIVisiory\ServiceWorkbench\ReportComparison as C;
$a=['service'=>'ga4','project_id'=>7,'scope'=>'SUPPLIED_DATASET','source'=>'USER_IMPORTED','version'=>'v514','url'=>null,'metrics'=>['revenue_cents'=>100],'metric_provenance'=>['revenue_cents'=>['value'=>100,'unit'=>'minor_currency_units','currency'=>'USD','source'=>'USER_IMPORTED','reliability'=>'USER_SUPPLIED','period'=>['kind'=>'SUPPLIED_DATE_RANGE','start'=>'2026-10-01','end'=>'2026-10-07']]]];
$a['metric_provenance']['revenue_cents']['sample_scope']=['source_context'=>['property'=>'demo-property','timezone'=>'UTC','sampled'=>false,'complete'=>true,'filters'=>[]]];
$b=$a;$b['metrics']['revenue_cents']=200;$b['metric_provenance']['revenue_cents']['value']=200;
assert(C::compare($a,$b)['status']==='COMPARABLE');
assert(C::compare($a,$b)['changes'][0]['currency']==='USD');
$same=$a;$same['metrics']['revenue_cents']=100.0;assert(C::compare($a,$same)['changes'][0]['change']==='UNCHANGED');
$b['metric_provenance']['revenue_cents']['currency']='EUR';assert(C::compare($a,$b)['changes']===[]);
$b=$a;$b['project_id']=8;assert(C::compare($a,$b)['status']==='INCOMPARABLE');
$b=$a;$b['metric_provenance']['revenue_cents']['period']['end']='2026-10-31';assert(C::compare($a,$b)['changes']===[]);
$b=$a;$b['metric_provenance']['revenue_cents']='corrupted';assert(C::compare($a,$b)['changes']===[]);
echo "PASS currency/project/period/provenance comparison boundaries\n";
