<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
use AIVisiory\Seo\CanonicalFactorCatalog as Catalog;
use AIVisiory\Seo\FactorEvidence;
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$registry=Catalog::load(__DIR__.'/../config/factors.json');
check(count($registry)===349,'registry count');
$empty=Catalog::report($registry, ['factors'=>[]]);
check($empty['counts']['NOT_MEASURED']===349,'no fabricated observations');
check($empty['factors']['A01']['recommendation']['type']==='COLLECT_EVIDENCE','missing source action');
$signals=['source'=>'HTML_ONLY'];
$observed=FactorEvidence::fromSignals($signals);
$report=Catalog::report($registry,$observed);
check(count($report['factors'])===349,'all factors represented');
check(array_sum($report['counts'])===349,'counts consistent');
check($report['certified']===0,'no false certification');
check($report['factors']['B01']['status']==='NOT_MEASURED','missing measurement');
$custom=['factors'=>['B01'=>['factor_id'=>'B01','status'=>'NEEDS_REVIEW','source'=>'HTML_ONLY','evidence'=>['title_count'=>0],'limitation'=>'Local HTML only']]];
$r=Catalog::report($registry,$custom);
check($r['factors']['B01']['recommendation']['type']==='EVIDENCE_BASED_REVIEW','review recommendation');
check($r['factors']['B01']['evidence']['title_count']===0,'preserve evidence');
foreach ([['factors'=>['ZZ99'=>['factor_id'=>'ZZ99','status'=>'OBSERVED']]], ['factors'=>['B01'=>['factor_id'=>'B01','status'=>'CERTIFIED']]]] as $bad) {
 $thrown=false;try{Catalog::report($registry,$bad);}catch(InvalidArgumentException $e){$thrown=true;}
 check($thrown,'reject invalid evidence');
}
check(!isset($r['factors']['A01']['evidence']['http_status']),'no invented status');
echo "PASS canonical catalog 349 factors; missing-data and invalid-evidence checks\n";
