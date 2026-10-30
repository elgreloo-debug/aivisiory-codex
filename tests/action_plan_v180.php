<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPresenter.php';
use AIVisiory\Seo\PageReportPresenter;
$r=['source'=>'LIVE_HTML','checks'=>[
 ['id'=>'title','status'=>'ISSUE','evidence'=>'Missing','recommendation'=>'Add title'],
 ['id'=>'h1','status'=>'PASS','evidence'=>'Present','recommendation'=>'None'],
 ['id'=>'http_status','status'=>'ISSUE','evidence'=>'HTTP 404','recommendation'=>'Fix status'],
]];
$a=PageReportPresenter::build($r);
if(count($a['action_plan'])!==2||$a['action_plan'][0]['finding_id']!=='http_status'||$a['action_plan'][1]['finding_id']!=='title')throw new RuntimeException('PRIORITY_ORDER');
if($a['completion']!==['total'=>2,'completed'=>0,'remaining'=>2])throw new RuntimeException('COMPLETION');
foreach($a['action_plan'] as $step){if($step['status']!=='NOT_STARTED'||$step['origin']!=='DETERMINISTIC_HTML'||!$step['verification']||!$step['evidence'])throw new RuntimeException('ACTION_METADATA');}
$r['checks'][0]['status']='PASS';$r['checks'][2]['status']='PASS';$b=PageReportPresenter::build($r);
if($b['action_plan']!==[]||$b['completion']['remaining']!==0||$b['next_action']!==null)throw new RuntimeException('EMPTY_PLAN');
echo "PASS: prioritized action plan, verification, provenance, empty-state\n";
