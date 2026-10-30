<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
require_once __DIR__.'/../src/Platform/ProviderResponseNormalizer.php';
use AIVisiory\Services\OfflineServiceGateway;
use AIVisiory\Services\LocalPageAnalyzer;
use AIVisiory\Services\OfflineEvidenceExecutors;
use AIVisiory\Platform\ProviderResponseNormalizer;
$pass=0;$skip=[];$fail=[];
function check235(bool $condition,string $name):void {global $pass,$fail;if($condition){$pass++;}else{$fail[]=$name;}}
function reject235(callable $fn,string $name):void {try{$fn();check235(false,$name);}catch(InvalidArgumentException $e){check235(true,$name);}}
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$services=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,512,JSON_THROW_ON_ERROR);
check235(count($services)===35 && count(array_unique($gateway->ids()))===35,'35 unique registered services');
check235(count(LocalPageAnalyzer::SUPPORTED)===14,'14 local processors');
foreach($services as $service){
 $id=$service['id'];
 check235(in_array($id,$gateway->ids(),true),'registered '.$id);
 check235(is_string($service['output_contract'])&&$service['output_contract']!=='','output contract '.$id);
 check235(is_array($service['inputs'])&&count($service['inputs'])>0,'inputs '.$id);
 check235(in_array($service['billing'],['quote_required_if_paid','free','none','included','quote_required'],true),'billing policy '.$id);
}
foreach(['rank_tracking','competitor_analysis','pagespeed','backlinks'] as $id){check235(in_array($id,$gateway->ids(),true),'four executor '.$id);}
reject235(fn()=>OfflineEvidenceExecutors::run('pagespeed',['url'=>'https://user:pass@example.org'],['source'=>'MOCK_FIXTURE','lighthouseResult'=>['categories'=>['performance'=>['score'=>0.5]]]]),'credentials rejected');
reject235(fn()=>OfflineEvidenceExecutors::run('pagespeed',['url'=>'https://example.org'],['source'=>'MOCK_FIXTURE','lighthouseResult'=>['categories'=>['performance'=>['score'=>1.01]]]]),'invalid performance rejected');
reject235(fn()=>OfflineEvidenceExecutors::run('backlinks',['domain_or_url'=>'example.org'],['source'=>'MOCK_FIXTURE','total_backlinks'=>2,'referring_domains'=>3]),'invalid backlink count');
reject235(fn()=>OfflineEvidenceExecutors::run('competitor_analysis',['url'=>'https://example.org','competitor_urls'=>['https://example.org']],['source'=>'MOCK_FIXTURE','metrics'=>[]]),'self competitor');
reject235(fn()=>OfflineEvidenceExecutors::run('rank_tracking',['keyword'=>'x','location'=>'Kyiv'],['source'=>'MOCK_FIXTURE','items'=>[['position'=>101,'url'=>'https://example.org']]]),'invalid rank');
// Retry safety: write-like calls must not be marked safe for automatic retries.
foreach(['groq','anthropic','dataforseo','google_gsc','google_ga4','pagespeed','paypal'] as $provider){
 try {
  $out=ProviderResponseNormalizer::normalize($provider,503,'{"error":{"message":"temporary"}}',false);
  check235(($out['retryable']??null)===false,'no automatic write retry '.$provider);
 }catch(Throwable $e){$fail[]='provider '.$provider.': '.$e->getMessage();}
}
// The HTML algorithm is run only if the real PHP DOM extension is present.
if(class_exists('DOMDocument')&&class_exists('DOMXPath')){
 $html='<!doctype html><html><head><title>Example</title><meta name="description" content="Example description"><meta name="viewport" content="width=device-width"><script type="application/ld+json">{"@context":"https://schema.org"}</script></head><body><h1>Visible title</h1><p>one two three</p><script>hidden words hidden words</script><style>.x{color:red}</style><img src="a.png" alt="A"></body></html>';
 foreach(LocalPageAnalyzer::SUPPORTED as $id){
  $input=['url'=>'https://example.org/page','html'=>$html];
  if($id==='search_intent')$input['query']='example';
  if($id==='fix_verification')$input['baseline']=['title'=>'Before'];
  $out=$gateway->executeLocal($id,$input);
  check235(($out['execution_kind']??'')==='LOCAL_HTML_PROCESSOR'&&($out['source']??'')==='USER_SUPPLIED_HTML','local end-to-end '.$id);
  check235(($out['status']??'')==='LOCAL_ANALYSIS_NOT_LIVE'&&array_key_exists('observed_at',$out)&&$out['observed_at']===null,'no fake live data '.$id);
 }
 $out=$gateway->executeLocal('content',['url'=>'https://example.org','html'=>$html]);
 check235(($out['metrics']['word_count']??null)===5,'visible words exclude scripts');
 $out=$gateway->executeLocal('schema',['url'=>'https://example.org','html'=>$html]);
 check235(($out['metrics']['json_ld_blocks']??null)===1,'schema block');
}else{$skip[]='14 real HTML execution paths: PHP ext-dom unavailable';}
$report=['status'=>$fail?'FAIL':($skip?'PARTIAL':'PASS'),'assertions_passed'=>$pass,'failed'=>$fail,'blocked'=>$skip,'service_count'=>count($services),'real_external_api_calls'=>0,'real_mysql_calls'=>0];
echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
exit($fail?1:0);
