<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$cases=[
 'rank_tracking'=>[['keyword'=>'seo audit','location'=>'Kyiv'],['items'=>[['position'=>3,'url'=>'https://example.org/a']]],['keyword'=>'seo audit','location'=>'Kyiv']],
 'competitor_analysis'=>[['url'=>'https://example.org','competitor_urls'=>['https://competitor.org']],['metrics'=>['competitor.org'=>['indexed_keywords'=>25]]],['site'=>'example.org','competitor_hosts'=>['competitor.org']]],
 'pagespeed'=>[['url'=>'https://example.org'],['lighthouseResult'=>['categories'=>['performance'=>['score'=>0.81]]]],['url'=>'https://example.org']],
 'backlinks'=>[['domain_or_url'=>'example.org'],['total_backlinks'=>120,'referring_domains'=>23],['domain'=>'example.org']],
];
$n=0;
foreach($cases as $id=>[$input,$payload,$binding]){
 $fixture=['source'=>'MOCK_FIXTURE','binding'=>['service'=>$id]+$binding]+$payload;
 $result=$gateway->executeBound($id,$input,$fixture);
 if(($result['execution_kind']??null)!=='BOUND_FIXTURE_PROCESSOR'||($result['fixture_bound']??null)!==true||!isset($result['output_contract']))throw new RuntimeException('INVALID_BOUND_RESULT '.$id);
 $n++;
 $invalid=$fixture;unset($invalid['binding']);
 try{$gateway->executeBound($id,$input,$invalid);throw new RuntimeException('UNBOUND_ACCEPTED');}catch(InvalidArgumentException $e){if($e->getMessage()!=='FIXTURE_BINDING_REQUIRED')throw $e;}$n++;
 $invalid=$fixture;$invalid['binding']['service']='pagespeed-wrong';
 try{$gateway->executeBound($id,$input,$invalid);throw new RuntimeException('WRONG_SERVICE_ACCEPTED');}catch(InvalidArgumentException $e){if($e->getMessage()!=='FIXTURE_BINDING_REQUIRED')throw $e;}$n++;
}
try{$gateway->executeBound('page_seo',['url'=>'https://example.org'],['source'=>'MOCK_FIXTURE']);throw new RuntimeException('UNSUPPORTED_ACCEPTED');}catch(InvalidArgumentException $e){if($e->getMessage()!=='BOUND_PROCESSOR_UNAVAILABLE')throw $e;}$n++;
echo "PASS gateway bound v328: $n checks\n";
