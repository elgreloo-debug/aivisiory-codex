<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Executor,HtmlServiceInput,ServiceInputProtocol};
$target='https://example.invalid/a';
$html='<html><head><title>Title</title></head><body><h1>Test</h1></body></html>';
foreach(ServiceInputProtocol::HTML_SERVICES as $service){
 HtmlServiceInput::bindUrl($service,compact('html'),$target);
 HtmlServiceInput::bindUrl($service,['html'=>$html,'url'=>'https://EXAMPLE.invalid:443/a#anchor'],$target);
 foreach(['https://example.invalid/b','https://example.invalid/a?lang=uk','http://example.invalid/a','https://other.invalid/a'] as $url){
  try{HtmlServiceInput::bindUrl($service,compact('url','html'),$target);throw new LogicException('MISMATCH_ACCEPTED');}
  catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_HTML_INPUT')throw $e;}
 }
}
foreach([[],['status'=>200,'observed_at'=>'2026-01-03T09:00:00Z']] as $http){
 $data=['url'=>'https://example.invalid/b','html'=>$html];
 if($http)$data['http_evidence']=$http;
 try{Executor::run('page_seo',$data,1,'en',['url'=>$target]);throw new LogicException('EXECUTOR_MISMATCH');}
 catch(InvalidArgumentException $e){if($e->getMessage()!==($http?'HTTP_CAPTURE_URL_MISMATCH':'INVALID_HTML_INPUT'))throw $e;}
}
echo 'PASS URL guard for '.count(ServiceInputProtocol::HTML_SERVICES)." HTML services and both Page SEO branches\n";
