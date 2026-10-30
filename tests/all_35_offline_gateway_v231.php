<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
$services=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,512,JSON_THROW_ON_ERROR);
$special=[
 'rank_tracking'=>[['keyword'=>'audit','location'=>'Kyiv'],['items'=>[['position'=>4,'url'=>'https://example.org/a']]]],
 'competitor_analysis'=>[['url'=>'https://example.org','competitor_urls'=>['https://other.org']],['metrics'=>['other.org'=>['indexed_keywords'=>20]]]],
 'pagespeed'=>[['url'=>'https://example.org'],['lighthouseResult'=>['categories'=>['performance'=>['score'=>0.72]]]]],
 'backlinks'=>[['domain_or_url'=>'example.org'],['total_backlinks'=>50,'referring_domains'=>10]],
];
$pass=0;$executors=0;$replays=0;
function expect231(bool $condition,string $label):void{global $pass;if(!$condition)throw new RuntimeException($label);$pass++;}
function reject231(callable $fn,string $message):void{try{$fn();}catch(InvalidArgumentException $e){expect231($e->getMessage()===$message,'expected '.$message.' got '.$e->getMessage());return;}throw new RuntimeException('Accepted invalid: '.$message);}
expect231(count($gateway->ids())===35,'registry size');
foreach($services as $service){
 $id=$service['id'];$input=[];
 foreach($service['inputs'] as $key){$input[$key]=match($key){'url'=>'https://example.org/a','oauth','oauth_property'=>'fixture-oauth','competitor_urls','competitors'=>['https://other.org'],'gsc_metrics','gsc','ga4','history','findings','baseline','rules','keywords','prompts'=>['sample'=>'value'],default=>'sample'};}
 if(isset($special[$id])){[$input,$data]=$special[$id];$fixture=['source'=>'MOCK_FIXTURE']+$data;$kind='FIXTURE_PROCESSOR';$executors++;}
 else{$fixture=['source'=>'MOCK_FIXTURE','output_contract'=>$service['output_contract'],'output'=>['fixture_case'=>'case_'.$id,'verified'=>false]];$kind='FIXTURE_REPLAY_ONLY';$replays++;}
 $out=$gateway->execute($id,$input,$fixture);
 expect231($out['service']===$id&&$out['source']==='MOCK_FIXTURE'&&$out['status']==='DEMO_NOT_LIVE'&&$out['observed_at']===null,'source:'.$id);
 expect231($out['execution_kind']===$kind&&$out['output_contract']===$service['output_contract'],'kind:'.$id);
 reject231(fn()=>$gateway->execute($id,$input,array_replace($fixture,['source'=>'LIVE'])),'MOCK_SOURCE_REQUIRED');
 foreach($service['inputs'] as $key){$missing=$input;unset($missing[$key]);reject231(fn()=>$gateway->execute($id,$missing,$fixture),'MISSING_INPUT:'.$key);}
 if($kind==='FIXTURE_REPLAY_ONLY'){
  reject231(fn()=>$gateway->execute($id,$input,array_replace($fixture,['output_contract'=>'wrong'])),'OUTPUT_CONTRACT_MISMATCH');
  reject231(fn()=>$gateway->execute($id,$input,array_replace($fixture,['output'=>['status'=>'LIVE']])),'RESERVED_OUTPUT_FIELDS');
  reject231(fn()=>$gateway->execute($id,$input,array_replace($fixture,['output'=>[]])),'MISSING_FIXTURE_OUTPUT');
 }
}
reject231(fn()=>$gateway->execute('not_registered',[],['source'=>'MOCK_FIXTURE']),'UNKNOWN_SERVICE');
echo json_encode(['status'=>'PASS','assertions'=>$pass,'registered'=>count($gateway->ids()),'fixture_processors'=>$executors,'fixture_replays_not_functional_executors'=>$replays,'live_api_calls'=>0,'billing_calls'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
