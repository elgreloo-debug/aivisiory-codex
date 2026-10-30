<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
use AIVisiory\Seo\PageReportPipeline;
$html='<html><head><title>DEMO bounded benchmark source</title></head><body><main><h1>DEMO</h1><p>'.str_repeat('Plain supplied content. ',100).'</p></main></body></html>';
$times=[];
for($i=0;$i<25;$i++){$start=hrtime(true);$r=PageReportPipeline::analyze($html,'https://example.invalid/a');$times[]=(hrtime(true)-$start)/1000000;}
sort($times);$limited=false;
try{PageReportPipeline::analyze(str_repeat('x',1048577),'https://example.invalid/a');}catch(InvalidArgumentException $e){$limited=true;}
if(!$limited)throw new RuntimeException('HTML_LIMIT_NOT_ENFORCED');
$result=['scope'=>'DEMO local analyzer microbenchmark, not production capacity or external API performance','iterations'=>count($times),'input_bytes'=>strlen($html),'p50_ms'=>$times[12],'p95_ms'=>$times[23],'peak_memory_bytes'=>memory_get_peak_usage(true),'report_bytes'=>strlen(json_encode($r)),'oversized_input_rejected'=>true];
file_put_contents(__DIR__.'/../verification/v513/performance.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result)."\n";
