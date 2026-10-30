<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\CanonicalFactorCatalog;
$registry=CanonicalFactorCatalog::load(__DIR__.'/../config/factors.json');
function rejects(callable $fn):void {try{$fn();}catch(InvalidArgumentException $e){return;}throw new RuntimeException('INVALID_INPUT_ACCEPTED');}
$good=['source'=>'HTML_ONLY','factors'=>['B01'=>['factor_id'=>'B01','source'=>'HTML_ONLY','status'=>'OBSERVED','evidence'=>['title_count'=>1]]]];
$r=CanonicalFactorCatalog::report($registry,CanonicalFactorCatalog::mergeObservations($good));
if($r['counts']['OBSERVED']!==1||$r['canonical_total']!==349)throw new RuntimeException('VALID_INPUT_REJECTED');
$bad=$good;$bad['factors']['B01']['source']='HTTP_CAPTURE';rejects(static fn()=>CanonicalFactorCatalog::mergeObservations($bad));
$bad=$good;unset($bad['factors']['B01']['evidence']);rejects(static fn()=>CanonicalFactorCatalog::report($registry,CanonicalFactorCatalog::mergeObservations($bad)));
$bad=$good;$bad['factors']['B01']['evidence']='not-array';rejects(static fn()=>CanonicalFactorCatalog::report($registry,CanonicalFactorCatalog::mergeObservations($bad)));
echo "FACTOR_EVIDENCE_CONTRACT_V323 PASS\n";
