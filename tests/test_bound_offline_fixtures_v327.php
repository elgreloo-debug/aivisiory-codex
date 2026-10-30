<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineEvidenceExecutors.php';
use AIVisiory\Services\OfflineEvidenceExecutors as E;
$cases=[
 ['rank_tracking',['keyword'=>'seo audit','location'=>'Kyiv'],['items'=>[['position'=>3,'url'=>'https://example.org/a']]],['keyword'=>'seo audit','location'=>'Kyiv'],'keyword'],
 ['competitor_analysis',['url'=>'https://example.org','competitor_urls'=>['https://competitor.org']],['metrics'=>['competitor.org'=>['indexed_keywords'=>25]]],['site'=>'example.org','competitor_hosts'=>['competitor.org']],'site'],
 ['pagespeed',['url'=>'https://example.org'],['lighthouseResult'=>['categories'=>['performance'=>['score'=>0.81]]]],['url'=>'https://example.org'],'url'],
 ['backlinks',['domain_or_url'=>'example.org'],['total_backlinks'=>120,'referring_domains'=>23],['domain'=>'example.org'],'domain'],
];
$n=0;
foreach($cases as [$id,$input,$fixture,$binding,$key]){
 $fixture['source']='MOCK_FIXTURE';$fixture['binding']=['service'=>$id]+$binding;
 $out=E::runBound($id,$input,$fixture);
 if(($out['fixture_bound']??false)!==true||$out['status']!=='DEMO_NOT_LIVE')throw new RuntimeException("bound failed $id");$n++;
 $bad=$fixture;$bad['binding'][$key]='another-target';
 try{E::runBound($id,$input,$bad);throw new RuntimeException('mismatch accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='FIXTURE_SUBJECT_MISMATCH')throw $e;}$n++;
 unset($bad['binding']);
 try{E::runBound($id,$input,$bad);throw new RuntimeException('missing binding accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='FIXTURE_BINDING_REQUIRED')throw $e;}$n++;
 $bad=$fixture;$bad['source']='LIVE';
 try{E::runBound($id,$input,$bad);throw new RuntimeException('live fixture accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='MOCK_SOURCE_REQUIRED')throw $e;}$n++;
}
echo "PASS bound fixture tests: $n assertions\n";
