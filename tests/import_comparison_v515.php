<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\{Executor,ReportComparison};
$f=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true)['inputs']['gsc'];$a=Executor::run('gsc',$f,1);$b=$a;$b['metric_provenance']['clicks']['sample_scope']['country']=['US'];
$r=ReportComparison::compare($a,$b);if(!in_array('SAMPLE_SCOPE_MISMATCH',array_column($r['not_measured'],'reason'),true))throw new RuntimeException('sample mismatch accepted');
$b=$a;$b['metric_provenance']['clicks']['period']=['kind'=>'UNKNOWN','start'=>'x','end'=>'x'];if(ReportComparison::compare($a,$b)['not_measured']===[])throw new RuntimeException('unknown period accepted');
$b=$a;$b['version']='old-method';if(ReportComparison::compare($a,$b)['status']!=='INCOMPARABLE')throw new RuntimeException('method mismatch accepted');
$b=$a;$b['metric_provenance']['clicks']['period']['end']='2026-02-30';if(ReportComparison::compare($a,$b)['not_measured']===[])throw new RuntimeException('impossible date accepted');
if(ReportComparison::compare($a,$a)['status']!=='INCOMPARABLE'||ReportComparison::compare($a,$a)['not_measured']===[])throw new RuntimeException('missing source context accepted');
echo "PASS sample scope, unknown period, methods, invalid calendar date, stable comparison\n";
