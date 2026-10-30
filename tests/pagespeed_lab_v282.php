<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Analyses.php';
use AIVisiory\ServiceWorkbench\Analyses;
foreach ([[0.0,'poor'],[0.49,'poor'],[0.5,'needs_improvement'],[0.89,'needs_improvement'],[0.9,'good'],[1.0,'good']] as [$score,$band]) {
 $result=Analyses::run('pagespeed',['observed_at'=>'2026-10-26T08:00:00Z','kind'=>'lab','lighthouse_performance'=>(float)$score]);
 if(($result['assessments']['lighthouse_performance']['band']??null)!==$band)throw new RuntimeException('Incorrect band for '.$score);
}
foreach([-0.1,1.1,'0.9'] as $invalid){try{Analyses::run('pagespeed',['observed_at'=>'2026-10-26T08:00:00Z','kind'=>'lab','lighthouse_performance'=>$invalid]);throw new RuntimeException('Accepted invalid score');}catch(InvalidArgumentException $e){}}
echo "PASS pagespeed lab score bands and invalid inputs\n";
