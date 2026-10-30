<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/RobotsMetaPolicy.php';
use AIVisiory\Seo\RobotsMetaPolicy;
$cases=[
 [['robots'=>'index, follow'],false,false],
 [['robots'=>'NOINDEX, FOLLOW'],true,false],
 [['robots'=>'none'],true,true],
 [['googlebot'=>'NONE'],true,true],
 [['robots'=>'index, nofollow'],false,true],
 [['robots'=>'index, noindex'],true,false],
 [['robots'=>'unavailable_after: 25 Jun 2030'],false,false],
 [['robots'=>'index','googlebot'=>'noindex'],true,false],
 [['robots'=>'nonindex, nonnofollow'],false,false],
 [['otherbot'=>'none'],false,false],
];
foreach($cases as $i=>$case){$actual=RobotsMetaPolicy::inspect($case[0]);if($actual['noindex']!==$case[1]||$actual['nofollow']!==$case[2])throw new RuntimeException('ROBOTS_CASE_'.($i+1));}
require_once __DIR__.'/../src/Seo/PageReportPresenter.php';
$ids=['http_status','title','h1','canonical','meta_description','image_alt','html_lang','viewport'];
$checks=array_map(static fn($id)=>['id'=>$id,'status'=>'PASS','evidence'=>'ok','recommendation'=>null],$ids);
$report=['source'=>'LIVE_HTML','checks'=>$checks,'html_signals'=>['noindex_meta_detected'=>RobotsMetaPolicy::inspect(['robots'=>'none'])['noindex']]];
$result=AIVisiory\Seo\PageReportPresenter::build($report);
if(!in_array('robots_noindex',array_column($result['findings'],'id'),true))throw new RuntimeException('ROBOTS_NONE_FINDING_MISSING');
echo 'PASS 11 robots meta policy and report integration checks'.PHP_EOL;
