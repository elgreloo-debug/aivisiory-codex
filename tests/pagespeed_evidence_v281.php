<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Analyses.php';
use AIVisiory\ServiceWorkbench\Analyses;
$r=Analyses::run('pagespeed',['observed_at'=>'2026-10-26T08:00:00Z','kind'=>'field_samples','lcp_ms'=>[1000,2500,4500,3000]]);
$a=$r['assessments']['lcp_ms'];
if($a['p75']!==3000 || $a['minimum']!==1000 || $a['maximum']!==4500 || $a['sample_count']!==4 || $a['band']!=='needs_improvement')throw new RuntimeException('BAD_P75_EVIDENCE');
if($a['thresholds']!==['good_max'=>2500,'poor_above'=>4000])throw new RuntimeException('BAD_THRESHOLDS');
try{Analyses::run('pagespeed',['observed_at'=>'2026-10-26T08:00:00Z','kind'=>'field_samples','lcp_ms'=>[1000,'3000']]);throw new RuntimeException('ACCEPTED_STRING_SAMPLE');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_METRIC')throw $e;}
echo "PASS performance evidence boundaries and validation\n";
