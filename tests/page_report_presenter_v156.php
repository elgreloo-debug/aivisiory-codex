<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPresenter.php';
use AIVisiory\Seo\PageReportPresenter;
$checks=[['id'=>'title','status'=>'ISSUE','evidence'=>'Missing','recommendation'=>'Add title'],['id'=>'h1','status'=>'PASS','evidence'=>'1','recommendation'=>null],['id'=>'http_status','status'=>'ISSUE','evidence'=>'HTTP 404','recommendation'=>'Fix status']];
$r=['source'=>'LIVE_HTML','checks'=>$checks,'html_signals'=>['noindex_meta_detected'=>true,'structured_data'=>['invalid_json'=>2]]];
$v=PageReportPresenter::build($r);
assert(count($v['findings'])===4);
if(count($v['findings'])!==4||$v['priorities']['critical']!==2||$v['priorities']['high']!==1||$v['priorities']['medium']!==1||$v['findings'][0]['id']!=='http_status'||$v['findings'][1]['id']!=='robots_noindex'||$v['next_action']!=='Fix status')throw new RuntimeException('PRESENTER_INCORRECT');
$r['checks'][]=$checks[0];try{PageReportPresenter::build($r);throw new RuntimeException('DUPLICATE_ACCEPTED');}catch(InvalidArgumentException $e){}
$r['source']='DEMO';try{PageReportPresenter::build($r);throw new RuntimeException('DEMO_ACCEPTED');}catch(InvalidArgumentException $e){}
echo "PASS: 12 assertions for prioritized actionable findings, noindex, invalid JSON-LD, duplicate and provenance guards\n";
