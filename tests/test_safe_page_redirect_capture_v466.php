<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SafePageFetcher.php';
require_once __DIR__.'/../src/Seo/HttpCaptureBinding.php';
require_once __DIR__.'/../src/Seo/HttpFactorEvidence.php';
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/Crawl/HttpInspector.php';
use AIVisiory\Seo\{SafePageFetcher,HttpCaptureBinding,HttpFactorEvidence};
use AIVisiory\Crawl\{HttpInspector,HttpTransport};
$transport=new class implements HttpTransport {
 public array $calls=[];
 public function get(string $url,int $maxBytes,int $timeoutMs):array {
  $this->calls[]=$url;$path=parse_url($url,PHP_URL_PATH)?:'/';
  $responses=[
   '/start'=>[301,['location'=>['/content/']],''],
   '/content/'=>[302,['location'=>['page']],''],
   '/content/page'=>[200,['content-type'=>['text/html; charset=utf-8'],'x-robots-tag'=>['index, follow']],'<html><title>Fixture title</title><a href="child">Child</a><a href="child">Another child</a></html>'],
   '/loop-a'=>[302,['location'=>['/loop-b']],''],
   '/loop-b'=>[302,['location'=>['/loop-a']],''],
  ];
  [$status,$headers,$body]=$responses[$path]??[404,['content-type'=>['text/plain']],'missing'];
  return ['url'=>$url,'status'=>$status,'headers'=>$headers,'body'=>$body,'fetched_at'=>'2026-10-28T00:00:00Z','ttfb_ms'=>32,'response_ms'=>71];
 }
};
$requested='https://fixture.example/start';$final='https://fixture.example/content/page';
$inspector=new HttpInspector($transport);$chain=$inspector->chain($requested,2097152,5,microtime(true)+2,true);
$page=SafePageFetcher::fromCapture($chain,$requested);
if($page['effective_url']!==$final||$page['status']!==200||count($page['http_capture']['responses'])!==3)throw new RuntimeException('REDIRECT_CAPTURE_RESULT_FAILED');
HttpCaptureBinding::assertMatches($page['http_capture'],$requested,$page['status']);
$factors=HttpFactorEvidence::fromCapture($page['http_capture'])['factors'];
if($factors['A08']['evidence']['redirect_hops']!==2||$factors['A09']['evidence']['repeated_url_in_capture']!==false||$factors['C04']['evidence']['captured_ttfb_ms']!==32.0)throw new RuntimeException('REDIRECT_FACTOR_EVIDENCE_FAILED');
$report=\AIVisiory\Seo\PageReportPipeline::analyze($page['html'],$requested,$page['status'],$page['http_capture']);
$targets=$report['html_signals']['normalized_internal_link_evidence']['most_repeated_targets'];
if($report['url']!==$requested||$report['canonical_factor_report']['factors']['A08']['evidence']['redirect_hops']!==2||!array_key_exists('https://fixture.example/content/child',$targets))throw new RuntimeException('REDIRECT_PAGE_REPORT_PIPELINE_FAILED');
$loop=$inspector->chain('https://fixture.example/loop-a',2097152,5,microtime(true)+2,true);
if($loop['state']!=='LOOP'||count($loop['hops'])!==2||in_array('https://attacker.example/', $transport->calls,true))throw new RuntimeException('REDIRECT_LOOP_OR_ORIGIN_GUARD_FAILED');
foreach([
 ['state'=>'LOOP','hops'=>[]],
 ['state'=>'REDIRECT_LIMIT','hops'=>[]],
 ['state'=>'CROSS_ORIGIN_BLOCKED','hops'=>[]],
] as $blocked){try{SafePageFetcher::fromCapture($blocked,$requested);throw new RuntimeException('BLOCKED_REDIRECT_ACCEPTED');}catch(RuntimeException $e){if($e->getMessage()==='BLOCKED_REDIRECT_ACCEPTED')throw $e;}}
$bad=$page['http_capture'];$bad['responses'][1]['headers']['location']=['https://attacker.example/'];
try{HttpCaptureBinding::assertMatches($bad,$requested,200);throw new RuntimeException('BROKEN_REDIRECT_CHAIN_ACCEPTED');}catch(DomainException $e){}
echo "PASS safe page redirect capture v466\n";
