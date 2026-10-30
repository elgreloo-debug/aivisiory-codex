<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPresenter.php';
use AIVisiory\Seo\PageReportPresenter;
$ids=['http_status','title','meta_description','h1','canonical','image_alt','html_lang','viewport'];
$checks=[];
foreach($ids as $id)$checks[]=['id'=>$id,'status'=>in_array($id,['title','meta_description'],true)?'ISSUE':'PASS','evidence'=>'observed','recommendation'=>'Fix '.$id];
$report=['source'=>'LIVE_HTML','checks'=>$checks,'html_signals'=>['noindex_meta_detected'=>true,'canonical_links'=>['/a','/b'],'images'=>['missing_alt_attribute'=>2],'headings'=>['h1'=>2],'structured_data'=>['invalid_json'=>1]]];
$out=PageReportPresenter::build($report);
if($out['priorities']!==['critical'=>1,'high'=>2,'medium'=>4,'low'=>0])throw new RuntimeException('PRIORITY_COUNT_MISMATCH: '.json_encode($out['priorities']));
if($out['findings'][0]['id']!=='robots_noindex')throw new RuntimeException('CRITICAL_NOT_FIRST');
if($out['next_action']===null)throw new RuntimeException('NEXT_ACTION_MISSING');
$report['checks'][]=$checks[0];
try{PageReportPresenter::build($report);throw new RuntimeException('DUPLICATE_CHECK_ACCEPTED');}catch(InvalidArgumentException $expected){}
$report['checks']=[];$report['source']='UNTRUSTED';
try{PageReportPresenter::build($report);throw new RuntimeException('UNTRUSTED_SOURCE_ACCEPTED');}catch(InvalidArgumentException $expected){}
echo "PASS: priorities, actionable recommendation, duplicate check and source validation\n";
