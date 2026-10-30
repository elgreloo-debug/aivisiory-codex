<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SeoOutcomeReport.php';
use AIVisiory\Seo\SeoOutcomeReport;
$old=['source'=>'LIVE_HTML','checks'=>[['id'=>'title','status'=>'ISSUE','evidence'=>'missing'],['id'=>'h1','status'=>'PASS']]];
$new=['source'=>'LIVE_HTML','checks'=>[['id'=>'title','status'=>'PASS','evidence'=>'present'],['id'=>'h1','status'=>'ISSUE']]];
$r=SeoOutcomeReport::build($old,$new,[['source'=>'GSC','metric'=>'clicks','before_period'=>['2026-08-01','2026-08-28'],'after_period'=>['2026-09-01','2026-09-28'],'comparison'=>['status'=>'OBSERVED_CHANGE','before'=>100,'after'=>125,'delta'=>25,'relative_pct'=>25,'direction'=>'IMPROVED']]]);
if($r['technical']['fixed']!==1||$r['technical']['new_issues']!==1||$r['business_metrics'][0]['relative_pct']!==25.0||!str_contains($r['attribution'],'not proof'))throw new RuntimeException('OUTCOME_MISMATCH');
$empty=SeoOutcomeReport::build($old,$new);if($empty['metric_status']!=='NO_CONNECTED_METRICS')throw new RuntimeException('FABRICATED_METRICS');
$ins=SeoOutcomeReport::build($old,$new,[['source'=>'GA4','metric'=>'organic_sessions','comparison'=>['status'=>'INSUFFICIENT_DATA']]]);if(isset($ins['business_metrics'][0]['delta']))throw new RuntimeException('FABRICATED_DELTA');
try{SeoOutcomeReport::build($old,$new,[['source'=>'GSC','metric'=>'revenue','comparison'=>['status'=>'OBSERVED_CHANGE']]]);throw new RuntimeException('INVALID_ACCEPTED');}catch(InvalidArgumentException $e){}
echo "PASS SEO outcome: verified technical fixes + observed metrics + no fabricated uplift\n";
