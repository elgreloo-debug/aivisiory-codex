<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
$g=new OfflineServiceGateway(__DIR__.'/../config/services.json');$n=0;
function check(bool $ok,string $label):void {global $n;if(!$ok)throw new RuntimeException($label);$n++;}
function invalid(callable $f,string $label):void {global $n;try{$f();}catch(InvalidArgumentException $e){$n++;return;}throw new RuntimeException('ACCEPTED_INVALID '.$label);}
$base=['gsc'=>['clicks'=>50,'impressions'=>500],'ga4'=>['sessions'=>200,'conversions'=>0]];
$r=$g->executeLocal('conversion_opportunities',$base);
check(count($r['result']['flags'])===1,'zero conversions must not duplicate flags');
check($r['result']['flags'][0]['code']==='NO_RECORDED_CONVERSIONS','zero flag');
$base['ga4']['conversions']=1;$r=$g->executeLocal('conversion_opportunities',$base);
check(count($r['result']['flags'])===1&&$r['result']['flags'][0]['code']==='LOW_RECORDED_CONVERSION_RATE','low rate');
$base['ga4']['conversions']=4;$r=$g->executeLocal('conversion_opportunities',$base);
check(count($r['result']['flags'])===0,'healthy rate');
foreach(['https://user:pass@example.com/','file:///etc/passwd','https://example.com/'.chr(10),'https://'] as $url){
 invalid(fn()=> $g->executeLocal('keyword_recommendations',['url'=>$url,'topic'=>'topic']),'keyword url');
}
foreach([['baseline'=>['gsc'=>3,'ga4'=>['sessions'=>1,'conversions'=>1]],'gsc'=>['clicks'=>1,'impressions'=>1],'ga4'=>['sessions'=>1,'conversions'=>1]],['baseline'=>['gsc'=>['clicks'=>1,'impressions'=>1],'ga4'=>['sessions'=>1,'conversions'=>1]],'gsc'=>['clicks'=>1,'impressions'=>1],'ga4'=>['sessions'=>1,'conversions'=>1]],['baseline'=>['gsc'=>['clicks'=>1,'impressions'=>1],'ga4'=>['sessions'=>1,'conversions'=>1]],'gsc'=>['clicks'=>-1,'impressions'=>1],'ga4'=>['sessions'=>1,'conversions'=>1]]] as $input){
 if($input['baseline']['gsc']===3||($input['gsc']['clicks']??0)<0)invalid(fn()=> $g->executeLocal('post_fix_impact',$input),'invalid nested metrics');
 else { $r=$g->executeLocal('post_fix_impact',$input);check($r['result']['attribution']==='NOT_ESTABLISHED','no attribution'); }
}
foreach(['ai_page_analysis','gsc','ga4','history','ai_mentions'] as $id){
 $inputs=['ai_page_analysis'=>['url'=>'https://example.com'],'gsc'=>['oauth_property'=>'demo'],'ga4'=>['oauth_property'=>'demo'],'history'=>['project'=>'demo'],'ai_mentions'=>['entity'=>'demo','prompts'=>['test']]];
 invalid(fn()=> $g->executeLocal($id,$inputs[$id]),'unavailable service '.$id);
}
echo "PASS $n consolidated edge assertions\n";
