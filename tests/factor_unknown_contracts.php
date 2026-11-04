<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\CanonicalFactorCatalog as C;
$registry=C::load(__DIR__.'/../config/factors.json');$report=C::report($registry,['factors'=>[]]);$checks=0;
foreach($registry as $id=>$definition){
 $factor=$report['factors'][$id];
 foreach([
  $factor['status']==='NOT_MEASURED',
  $factor['source']===null&&$factor['evidence']===[],
  $factor['certified']===false,
  $factor['recommendation']['type']==='COLLECT_EVIDENCE'&&$factor['recommendation']['claim']==='UNVERIFIED',
  $factor['recommendation']['confidence']['value']===null&&$factor['recommendation']['business_impact']['revenue']===null,
  $factor['recommendation']['cost_basis']['amount']===null,
 ] as $ok){if(!$ok)throw new RuntimeException($id.' unknown was converted into measured/success/zero');$checks++;}
 // Imported observations cannot pretend to be independently verified provider results.
 try{C::report($registry,['factors'=>[$id=>['factor_id'=>$id,'status'=>'OBSERVED','source'=>'VERIFIED_LIVE_PROVIDER','evidence'=>['value'=>0]]]]);throw new LogicException($id.' forged source accepted');}
 catch(InvalidArgumentException $e){if($e->getMessage()!=='UNTRUSTED_FACTOR_OBSERVATION')throw $e;$checks++;}
}
if($report['counts']!==['OBSERVED'=>0,'NEEDS_REVIEW'=>0,'NOT_MEASURED'=>349])throw new RuntimeException('Unknown total mismatch');
echo "PASS $checks unknown/provenance assertions across349 factors; no semantic certification\n";
