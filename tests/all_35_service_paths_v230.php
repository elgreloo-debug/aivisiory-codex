<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineEvidenceExecutors.php';
use AIVisiory\Services\OfflineEvidenceExecutors as E;
$services=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,512,JSON_THROW_ON_ERROR);
$contracts=json_decode(file_get_contents(__DIR__.'/../config/service_execution_contracts_v42.json'),true,512,JSON_THROW_ON_ERROR);
$byId=array_column($contracts,null,'id');$pass=0;$gaps=[];
function check230(bool $ok,string $why):void{global $pass;if(!$ok)throw new RuntimeException($why);$pass++;}
$cases=[
 'rank_tracking'=>[['keyword'=>'seo audit','location'=>'Kyiv'],['source'=>'MOCK_FIXTURE','items'=>[['position'=>3,'url'=>'https://example.org/a']]],'observations'],
 'competitor_analysis'=>[['url'=>'https://example.org','competitor_urls'=>['https://competitor.org']],['source'=>'MOCK_FIXTURE','metrics'=>['competitor.org'=>['indexed_keywords'=>25]]],'comparisons'],
 'pagespeed'=>[['url'=>'https://example.org'],['source'=>'MOCK_FIXTURE','lighthouseResult'=>['categories'=>['performance'=>['score'=>0.81]]]],'performance_score'],
 'backlinks'=>[['domain_or_url'=>'example.org'],['source'=>'MOCK_FIXTURE','total_backlinks'=>120,'referring_domains'=>23],'total_backlinks'],
];
foreach($services as $s){
 $id=$s['id'];check230(isset($byId[$id]),"contract:$id");
 check230(($byId[$id]['request']['required']??null)===$s['inputs'],"input-contract:$id");
 if(isset($cases[$id])){
  [$input,$fixture,$field]=$cases[$id];$out=E::run($id,$input,$fixture);
  check230(array_key_exists($field,$out)&&$out['source']==='MOCK_FIXTURE'&&$out['status']==='DEMO_NOT_LIVE',"execution:$id");
  try{E::run($id,$input,array_replace($fixture,['source'=>'LIVE']));throw new RuntimeException('accepted fabricated live data');}catch(InvalidArgumentException $e){check230($e->getMessage()==='MOCK_SOURCE_REQUIRED',"source-guard:$id");}
 }else{$gaps[]=$id;}
}
check230(count($services)===35,'35 declared services');
check230(count($cases)===4,'4 concrete fixture executors');
echo json_encode(['pass'=>$pass,'executed_service_fixtures'=>array_keys($cases),'contract_only_services'=>$gaps,'functional_e2e_verified'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
