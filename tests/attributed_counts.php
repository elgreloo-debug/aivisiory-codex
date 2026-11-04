<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/AttributedCount.php';require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/MetricText.php';require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
use AIVisiory\ServiceWorkbench\{AttributedCount as C,Executor as E,MetricText,Csv};
$n=0;
foreach([[0,0],[3,3],['3.0000000',3],['0.25',.25],[.1,.1],[.000001,.000001],['1000000000000',1000000000000]] as [$input,$expected]){if(C::normalize($input)!==$expected)throw new RuntimeException('normalize expected count');$n++;}
if(C::add(.1,.2)!==.3||C::add(.999999,.000001)!==1||C::add(1000000000000,1000000000000)!==2000000000000)throw new RuntimeException('exact carry or large integer regression');$n+=3;
$total=0;for($i=0;$i<10000;$i++)$total=C::add($total,.000001);if($total!==.01)throw new RuntimeException('micro-count accumulation drift');$n++;
foreach(['-0.1','0.1234567','1000000000000.000001','999999999999.999999','1e2',NAN,INF,true,[]] as $bad){try{C::normalize($bad);throw new LogicException('invalid attribution accepted');}catch(InvalidArgumentException $e){$n++;}}
try{C::add(C::MAX_TOTAL,1);throw new LogicException('total overflow accepted');}catch(InvalidArgumentException $e){$n++;}
try{C::add(C::MAX_TOTAL,.1);throw new LogicException('fraction silently lost');}catch(InvalidArgumentException $e){$n++;}
$csv="Date,Page,Session default channel group,Sessions,Key events,Total revenue,Currency\n20261020,https://example.org/a,organic,2,0.1,-1.25,USD\n20261020,https://example.org/b,organic,3,0.2,1.00,USD\n";$r=E::run('ga4',['_csv'=>$csv],1);if($r['metrics']['conversions']!==.3||$r['metrics']['revenue_cents']!==-25||$r['metrics']['conversion_rate']!==null)throw new RuntimeException('CSV fraction/net revenue/session distinction');$n++;
$large=C::normalize('123456789.123456');if(!str_contains(MetricText::value(['value'=>$large,'unit'=>'count'],MetricText::labels('ru')),'123456789.123456')||!str_contains(Csv::render(['conversions'=>$large]),'123456789.123456'))throw new RuntimeException('fractional precision lost in display/export');$n++;
echo "PASS $n exact attributed count checks\n";
