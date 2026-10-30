<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPresenter.php';
use AIVisiory\Seo\PageReportPresenter;
$checks=[];foreach(['http_status','title','h1','canonical','meta_description','image_alt','html_lang','viewport'] as $id){$checks[]=['id'=>$id,'status'=>in_array($id,['h1','image_alt'],true)?'ISSUE':'PASS','evidence'=>'test','recommendation'=>'Fix '.$id];}
$r=['source'=>'LIVE_HTML','checks'=>$checks,'html_signals'=>['headings'=>['h1'=>3],'images'=>['missing_alt_attribute'=>2],'canonical_links'=>[]]];
$a=PageReportPresenter::build($r);$ids=array_column($a['findings'],'id');
foreach(['h1','image_alt'] as $id){if(count(array_filter($ids,static fn($v)=>$v===$id))!==1)throw new RuntimeException('DUPLICATE_ISSUE:'.$id);}
if(in_array('multiple_h1',$ids,true)||in_array('missing_image_alt',$ids,true))throw new RuntimeException('DUPLICATE_RECOMMENDATION');
$r['checks'][2]['status']='PASS';$b=PageReportPresenter::build($r);if(!in_array('multiple_h1',array_column($b['findings'],'id'),true))throw new RuntimeException('MISSING_EXTRA_H1');
echo "PASS: findings deduplicated and independent signals preserved\n";
