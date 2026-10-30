<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPresenter.php';
use AIVisiory\Seo\PageReportPresenter;
$ids=['http_status','title','h1','canonical','meta_description','image_alt','html_lang','viewport'];
$checks=array_map(static fn($id)=>['id'=>$id,'status'=>'PASS','evidence'=>'ok','recommendation'=>null],$ids);
$base=['source'=>'LIVE_HTML','checks'=>$checks,'html_signals'=>['images'=>['missing_alt_attribute'=>0,'empty_alt'=>3]]];
$result=PageReportPresenter::build($base);
if(count($result['findings'])!==0)throw new RuntimeException('DECORATIVE_ALT_FALSE_POSITIVE');
$base['checks'][]=$checks[0];
try {PageReportPresenter::build($base);throw new RuntimeException('DUPLICATE_CHECK_ACCEPTED');}
catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_CHECK')throw $e;}
$base['checks']=$checks;
$base['html_signals']['images']['missing_alt_attribute']=2;
$result=PageReportPresenter::build($base);
if(!in_array('missing_image_alt',array_column($result['findings'],'id'),true))throw new RuntimeException('MISSING_ALT_NOT_REPORTED');
if(class_exists('DOMDocument')&&function_exists('mb_strlen')){
 require_once __DIR__.'/../src/Seo/PageAnalyzer.php';
 $html='<html lang="en"><head><title>Reasonably descriptive title for a page</title><meta name="description" content="A sufficiently descriptive description of the current page for a simple HTML analysis test."><meta name="viewport" content="width=device-width"><link rel="canonical" href="https://example.com/"></head><body><h1>Test</h1><img src="decoration.png" alt=""></body></html>';
 $r=AIVisiory\Seo\PageAnalyzer::analyze($html,'https://example.com/');
 $alt=array_values(array_filter($r['checks'],static fn($v)=>$v['id']==='image_alt'));
 if(count($alt)!==1||$alt[0]['status']!=='PASS')throw new RuntimeException('EMPTY_ALT_FALSE_POSITIVE');
 echo "PASS: report validation, alt semantics, DOM analysis\n";
}else echo "PASS: report validation and alt semantics; DOM execution SKIPPED (extensions unavailable)\n";
