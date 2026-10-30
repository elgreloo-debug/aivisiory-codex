<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$ids=$gateway->ids();
if(count($ids)!==35 || count(array_unique($ids))!==35)throw new RuntimeException('INVALID_REGISTRY');
$fixture=['source'=>'MOCK_FIXTURE','binding'=>['service'=>'pagespeed','url'=>'https://example.org/'],'lighthouseResult'=>['categories'=>['performance'=>['score'=>0.83]]]];
$out=$gateway->executeVerified('pagespeed',['url'=>'https://example.org/'],$fixture);
if(($out['performance_score']??null)!==83 || ($out['fixture_bound']??null)!==true || ($out['source']??null)!=='MOCK_FIXTURE')throw new RuntimeException('BOUND_GATEWAY_FAILED');
function reject330(callable $run,string $expected):void {
 try{$run();}catch(InvalidArgumentException|DomainException $e){if($e->getMessage()!==$expected)throw $e;return;}
 throw new RuntimeException('ACCEPTED_UNSAFE_INPUT:'.$expected);
}
reject330(fn()=> $gateway->executeVerified('pagespeed',['url'=>'https://other.org/'],$fixture),'FIXTURE_SUBJECT_MISMATCH');
reject330(fn()=> $gateway->executeVerified('pagespeed',['url'=>'https://example.org/']),'BOUND_FIXTURE_REQUIRED');
reject330(fn()=> $gateway->executeVerified('unknown',[]),'UNKNOWN_SERVICE');
// A fixture-only fallback must never be interpreted as a real local execution.
$local=array_unique(array_merge(
 AIVisiory\Services\LocalPageAnalyzer::SUPPORTED,
 AIVisiory\Services\LocalDataProcessors::SUPPORTED,
 AIVisiory\Services\LocalAdditionalProcessors::SUPPORTED,
 AIVisiory\Services\LocalOperationalProcessors::SUPPORTED
));
$bound=['rank_tracking','competitor_analysis','pagespeed','backlinks'];
$unavailable=array_values(array_diff($ids,$local,$bound));
if(!$unavailable)throw new RuntimeException('EXPECTED_UNAVAILABLE_SERVICES');
foreach($unavailable as $id)reject330(fn()=> $gateway->executeVerified($id,[]),'SERVICE_NEEDS_CONNECTION_OR_IMPLEMENTATION');
$localId=AIVisiory\Services\LocalPageAnalyzer::SUPPORTED[0];
reject330(fn()=> $gateway->executeVerified($localId,[],$fixture),'LOCAL_SERVICE_REJECTS_FIXTURE');
echo 'PASS verified gateway v330: '.count($local).' local, '.count($bound).' bound, '.count($unavailable).' unavailable'.PHP_EOL;
