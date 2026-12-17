<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SafePageFetcher.php';
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\Crawl\{HttpTransport,HttpInspector};
use AIVisiory\Seo\{SafePageFetcher,PageReportPipeline,HttpFactorEvidence};
use AIVisiory\ServiceWorkbench\Executor;

final class A01TestTransport implements HttpTransport {
 public function __construct(private int $status, private bool $redirect=false){}
 public function get(string $url,int $maxBytes,int $timeoutMs):array {
  if(!$this->status)throw new RuntimeException('TRANSPORT_TIMEOUT');
  $redirect=$this->redirect&&!str_ends_with($url,'/target');
  return ['url'=>$url,'status'=>$redirect?302:$this->status,
   'headers'=>$redirect?['location'=>['/target']]:($this->status>=400?[]:['content-type'=>['text/html']]),
   'body'=>$this->status>=400?'PRIVATE_ERROR_BODY':'<html><body><h1>Example</h1></body></html>',
   'fetched_at'=>'2026-01-03T09:00:00Z','response_ms'=>20,'ttfb_ms'=>10];
 }
}
function a01Report(string $url,int $status,bool $redirect=false):array {
 $page=SafePageFetcher::fetch($url,true,new HttpInspector(new A01TestTransport($status,$redirect)));
 return PageReportPipeline::fromPageCheck($page,$url);
}
if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
$url='https://example.com/a';
for($code=100;$code<=599;$code++){
 $item=HttpFactorEvidence::fromCapture(['source'=>'HTTP_CAPTURE','responses'=>[['status'=>$code,'url'=>$url]]])['factors']['A01'];
 if($item['evidence']['final_status']!==$code||$item['evidence']['terminal_success']!==(intdiv($code,100)===2)
    ||$item['status']!==(intdiv($code,100)===2?'OBSERVED':'NEEDS_REVIEW'))throw new LogicException("STATUS_$code");
}
foreach([200,400,404,410,429,500,503,599] as $code)foreach([false,true] as $redirect){
 $r=a01Report($url,$code,$redirect);
 $item=$r['canonical_factor_report']['factors']['A01'];
 if($item['evidence']['response_count']!==($redirect?2:1)||$item['evidence']['final_status']!==$code)throw new LogicException('CHAIN');
 if($code>=400&&($r['source']!=='HTTP_STATUS_ONLY'||$r['factor_coverage_summary']['measured_total']!==1||
  isset($r['html_signals'])||str_contains(json_encode($r,JSON_THROW_ON_ERROR),'PRIVATE_ERROR_BODY')))throw new LogicException('ERROR_PAGE_LEAK');
}
try{a01Report($url,0);throw new LogicException('TIMEOUT_REPORTED');}
catch(RuntimeException $e){if($e->getMessage()!=='TRANSPORT_TIMEOUT')throw $e;}
$data=['html'=>'<html><body>Test</body></html>','url'=>$url,'http_evidence'=>['status'=>404,'observed_at'=>'2026-01-03T09:00:00Z']];
foreach(['INVALID_CAPTURE_TIME','HTTP_CAPTURE_URL_MISMATCH'] as $reason){
 $bad=$data;
 if($reason==='INVALID_CAPTURE_TIME')$bad['http_evidence']['observed_at']='2999-01-01T00:00:00Z';
 else $bad['url'].='/wrong';
 try{Executor::run('page_seo',$bad,1,'en',['url'=>$url]);throw new LogicException('BAD_CAPTURE');}
 catch(InvalidArgumentException $e){if($e->getMessage()!==$reason)throw $e;}
}
echo "PASS 500 statuses, 16 direct/redirect checks, timeout and imported evidence guards\n";
