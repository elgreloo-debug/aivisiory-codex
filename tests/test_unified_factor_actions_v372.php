<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Seo/PageReportPresenter.php';
require_once dirname(__DIR__).'/src/Seo/FactorRecommendationRules.php';
use AIVisiory\Seo\PageReportPresenter;
use AIVisiory\Seo\FactorRecommendationRules;
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$rules=['B19'=>['missing_nearby_answer_candidates'=>2],'B16'=>['empty_text_anchors'=>3],'G14'=>['empty_headings'=>1]];
$factors=[];foreach($rules as $id=>$e){$a=FactorRecommendationRules::forFactor($id,'NEEDS_REVIEW',$e);check(is_array($a),$id.' action missing');$factors[$id]=['status'=>'NEEDS_REVIEW','recommendation'=>$a];}
$factors['G09']=['status'=>'NOT_MEASURED','recommendation'=>['type'=>'COLLECT_EVIDENCE','text'=>'Not measured']];
$factors['D05']=['status'=>'NEEDS_REVIEW','recommendation'=>['type'=>'MANUAL_REVIEW','text'=>'Generic']];
$report=['source'=>'LIVE_HTML','checks'=>[],'canonical_factor_report'=>['factors'=>$factors]];
$r=PageReportPresenter::build($report);
check(count($r['findings'])===3,'expected exactly three grounded findings');
check(count($r['action_plan'])===3,'action plan must match findings');
check($r['completion']['remaining']===3,'completion mismatch');
foreach(['factor_B19','factor_B16','factor_G14'] as $id)check(count(array_filter($r['findings'],static fn($v)=>$v['id']===$id))===1,$id.' missing');
check($r['next_action']!==null,'next action missing');
$report['canonical_factor_report']['factors']['A03']=['status'=>'NEEDS_REVIEW','recommendation'=>FactorRecommendationRules::forFactor('A03','NEEDS_REVIEW',['meta_noindex'=>true])];
$report['html_signals']=['noindex_meta_detected'=>true];
$r=PageReportPresenter::build($report);
check(count(array_filter($r['findings'],static fn($v)=>$v['id']==='factor_A03'))===0,'duplicate noindex');
check(count(array_filter($r['findings'],static fn($v)=>$v['id']==='robots_noindex'))===1,'noindex absent');
echo "PASS unified canonical factor actions v372\n";
