<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
use AIVisiory\Services\OfflineServiceGateway;
use AIVisiory\Services\LocalPageAnalyzer;
$g=new OfflineServiceGateway(__DIR__.'/../config/services.json');$n=0;
if(!class_exists('DOMDocument')){echo 'SKIP: PHP DOM extension unavailable; runtime processing not verified'.PHP_EOL;exit(0);}
$html='<html><head><title>Example</title><meta name="description" content="Summary"><meta name="viewport" content="width=device-width"></head><body><h1>Hello</h1><img src="x"><a href="#">Bad</a><p>Some sample text</p></body></html>';
foreach(LocalPageAnalyzer::SUPPORTED as $service){
 $input=['url'=>'https://example.org/test','html'=>$html];if($service==='search_intent')$input['query']='test';if($service==='fix_verification')$input['baseline']=['title'=>'Before','h1_count'=>0,'description'=>'Before description'];
 $result=$g->executeLocal($service,$input);
 if($result['service']!==$service||$result['execution_kind']!=='LOCAL_HTML_PROCESSOR'||$result['status']!=='LOCAL_ANALYSIS_NOT_LIVE'||!isset($result['metrics']))throw new RuntimeException($service);
 $n++;
}
try{$g->executeLocal('gsc',['oauth_property'=>'x','period'=>'2026-10','url'=>'https://example.org']);throw new RuntimeException('gsc accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='LOCAL_PROCESSOR_UNAVAILABLE')throw $e;$n++;}
try{$g->executeLocal('metadata',['url'=>'https://example.org','html'=>'']);throw new RuntimeException('empty accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_HTML')throw $e;$n++;}
try{$g->executeLocal('metadata',['url'=>'file:///etc/passwd','html'=>$html]);throw new RuntimeException('bad url accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_URL')throw $e;$n++;}
echo "PASS $n local assertions\n";
