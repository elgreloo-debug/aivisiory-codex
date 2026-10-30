<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\CanonicalFactorCatalog;
function check318(bool $v,string $msg):void {if(!$v)throw new RuntimeException($msg);}
$registry=CanonicalFactorCatalog::load(__DIR__.'/../config/factors.json');
$cases=['B01'=>['empty_title_count'=>1],'B02'=>['empty_description_count'=>2],'B03'=>['empty_h1_count'=>1],'B14'=>['missing_alt_attribute'=>3],'B16'=>['generic_anchors'=>2],'A24'=>['invalid_json_blocks'=>1],'A11'=>['http_on_https_candidates'=>1],'A26'=>['error_response_count'=>2]];
$obs=[];
foreach($cases as $id=>$e) $obs[$id]=['factor_id'=>$id,'status'=>'NEEDS_REVIEW','source'=>'HTML_ONLY','evidence'=>$e];
$r=CanonicalFactorCatalog::report($registry,['factors'=>$obs]);
check318(count($r['factors'])===349,'349 records');
foreach($cases as $id=>$e){$rec=$r['factors'][$id]['recommendation'];check318($rec['type']==='EVIDENCE_BASED_REVIEW',$id.' rule');check318($rec['trigger']['count']===array_values($e)[0],$id.' trigger');}
check318($r['factors']['A01']['recommendation']['type']==='COLLECT_EVIDENCE','missing stays unmeasured');
$obs['B01']['status']='OBSERVED';$r=CanonicalFactorCatalog::report($registry,['factors'=>$obs]);
check318($r['factors']['B01']['recommendation']['type']==='VERIFY_CONTEXT','no false remediation for observed');
$obs['B01']['status']='NEEDS_REVIEW';$obs['B01']['evidence']=['empty_title_count'=>'invalid'];$r=CanonicalFactorCatalog::report($registry,['factors'=>$obs]);
check318($r['factors']['B01']['recommendation']['type']==='MANUAL_REVIEW','invalid evidence does not trigger rule');
echo "PASS factor recommendations v318\n";
