<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\{Executor,ReportComparison};
$f=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,512,JSON_THROW_ON_ERROR)['inputs']['gsc'];
$withoutSource=Executor::run('gsc',$f,1);
$missing=ReportComparison::compare($withoutSource,$withoutSource);
if($missing['status']!=='INCOMPARABLE'||!in_array('MISSING_SOURCE_CONTEXT',array_column($missing['not_measured'],'reason'),true))throw new RuntimeException('missing source context accepted');
$a=$withoutSource;
$syntheticContext=['property'=>'sc-domain:example.org','timezone'=>'UTC','filters'=>[],'sampled'=>false,'complete'=>true];
foreach($a['metric_provenance'] as &$provenance){
 if(is_array($provenance)){$provenance['sample_scope']??=[];$provenance['sample_scope']['source_context']=$syntheticContext;}
}
unset($provenance);
$b=$a;$b['metric_provenance']['clicks']['sample_scope']['country']=['US'];
$r=ReportComparison::compare($a,$b);
if(!in_array('SAMPLE_SCOPE_MISMATCH',array_column($r['not_measured'],'reason'),true))throw new RuntimeException('sample mismatch accepted');
$b=$a;$b['metric_provenance']['clicks']['period']=['kind'=>'UNKNOWN','start'=>'x','end'=>'x'];
if(ReportComparison::compare($a,$b)['not_measured']===[])throw new RuntimeException('unknown period accepted');
$b=$a;$b['version']='old-method';
if(ReportComparison::compare($a,$b)['status']!=='INCOMPARABLE')throw new RuntimeException('method mismatch accepted');
$b=$a;$b['metric_provenance']['clicks']['period']['end']='2026-02-30';
if(ReportComparison::compare($a,$b)['not_measured']===[])throw new RuntimeException('impossible date accepted');
echo "PASS missing source fail-closed; synthetic explicit source sample scope, unknown period, methods, invalid calendar date\n";
