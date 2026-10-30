<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageAnalyzer.php';
use AIVisiory\Services\LocalPageAnalyzer as A;
$checks=0;
function reject(string $service,array $input,string $code):void {
 global $checks;
 try { A::run($service,$input); } catch (InvalidArgumentException $e) {
  if($e->getMessage()!==$code)throw new RuntimeException("Unexpected code: {$e->getMessage()}");
  $checks++;return;
 }
 throw new RuntimeException("Accepted invalid input for {$service}");
}
$good=['url'=>'https://example.com/page','html'=>'<html><head><title>Test</title></head><body><h1>Hi</h1></body></html>'];
foreach(A::SUPPORTED as $service){
 reject($service,['url'=>'https://user:secret@example.com','html'=>$good['html']],'INVALID_URL');
 reject($service,['url'=>'javascript:alert(1)','html'=>$good['html']],'INVALID_URL');
 reject($service,['url'=>"https://example.com/\r\nInjected",'html'=>$good['html']],'INVALID_URL');
 reject($service,['url'=>$good['url'],'html'=>str_repeat('A',1048577)],'INVALID_HTML');
 reject($service,['url'=>$good['url'],'html'=>'  '],'INVALID_HTML');
 reject($service,['url'=>$good['url'],'html'=>[]],'INVALID_HTML');
}
try{A::run('unknown',$good);throw new RuntimeException('Unknown service accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='LOCAL_PROCESSOR_UNAVAILABLE')throw $e;$checks++;}
if(!class_exists('DOMDocument')){
 try{A::run('metadata',$good);throw new RuntimeException('Missing DOM silently passed');}
 catch(RuntimeException $e){if($e->getMessage()!=='PHP_DOM_EXTENSION_REQUIRED')throw $e;$checks++;}
}
echo "PASS $checks adversarial validation checks (DOM positive execution ".(class_exists('DOMDocument')?'available':'blocked').")\n";
