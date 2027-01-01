<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/SafePageFetcher.php';
require_once __DIR__.'/../src/Seo/HttpCaptureBinding.php';
require_once __DIR__.'/../src/Seo/HttpFactorEvidence.php';
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/Seo/TrustedInternalLinks.php';
require_once __DIR__.'/../src/Seo/SiteInternalLinkGraph.php';
require_once __DIR__.'/../src/Crawl/HttpInspector.php';
use AIVisiory\Seo\{SafePageFetcher,HttpCaptureBinding,HttpFactorEvidence,TrustedInternalLinks,SiteInternalLinkGraph};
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
$child='https://fixture.example/content/child';
$links=TrustedInternalLinks::extract($page['html'],$requested,$page['effective_url']);
$graph=SiteInternalLinkGraph::analyze([['url'=>$report['url'],'links'=>$links],['url'=>$child,'links'=>[]]]);
if($links!==[$child]||$graph['result']['edges']!==[['from'=>$requested,'to'=>$child]])throw new RuntimeException('REDIRECT_GRAPH_BINDING_FAILED');
foreach([
 ['<base href="//outside.example/"><a href="contacts/">external</a><a href="/ru/contacts/">external</a>'.
  '<a href="https://fixture.example:9090/other">port</a><a href="'.$child.'">inside</a>',[$child]],
 ['<base href="/путь/"><a href="нова сторінка">URL</a><a href="./нова%20сторінка#two">again</a>',
  ['https://fixture.example/'.rawurlencode('путь').'/'.rawurlencode('нова сторінка')]],
 ['<noscript><base href="https://other.example/"><a href="/unused">decoy</a></noscript><a href="child">real</a>',[$child]],
 ['<a href="#section">local</a><a href="?sort=a&amp;limit=5#start">query</a>',[$final.'?sort=a&limit=5']],
 ['<base href="../catalog/"><base href="/ignored/"><a href="?k=1">query</a><a href="./a#one">a</a>'.
  '<a href="//FIXTURE.example:443/catalog/a#two">duplicate</a>', ['https://fixture.example/catalog/?k=1','https://fixture.example/catalog/a']],
 ['<base href="/help/"><a href="#top">help</a>',['https://fixture.example/help/']],
 ['<base href="//outside.example/"><a href="entry">outside</a><a href="/a">outside</a><a href="'.$child.'">inside</a>',[$child]],
 ['<base href="https://user@fixture.example/"><a href="entry">ambiguous</a><a href="'.$child.'">inside</a>',[$child]],
 ['<a href="http://fixture.example/pay">http</a><a href="//fixture.example:8443/a">port</a><a href="mailto:x@example.org">mail</a>',[]],
 ['<template><base href="/ignored/"><a href="/unused">unused</a></template><a href="child">real</a>',[$child]],
] as $i=>[$html,$expected]){
 if(TrustedInternalLinks::extract($html,$requested,$final)!==$expected)throw new RuntimeException("PROJECT_GRAPH_CASE_$i");
 $signals=AIVisiory\Seo\HtmlSignals::inspect($html,$requested,null,$final);
 $normalized=$signals['normalized_internal_link_evidence'];
 if($normalized['unique_internal_targets']!==count($expected)
     ||$signals['links']['internal']!==$signals['internal_linking']['internal_links']
     ||$signals['links']['internal']!==$normalized['counts']['internal']
     ||$signals['links']['external']!==$signals['internal_linking']['external_links']
     ||$signals['links']['external']!==$normalized['counts']['external']
     ||$signals['broken_links_status']!=='NOT_CHECKED')throw new RuntimeException("PAGE_GRAPH_DISAGREEMENT_$i");
 if($i===0&&($signals['links']['internal']!==1||$signals['links']['external']!==3))throw new RuntimeException('EXTERNAL_BASE_OR_PORT');
 if($i===1&&($normalized['repeated_internal_links']!==1||$normalized['most_repeated_targets']!==[$expected[0]=>2]))throw new RuntimeException('UNICODE_LINK_COUNT');
}
$port='https://fixture.example:8443/catalog/';
if(TrustedInternalLinks::extract('<a href="?q=1">same</a><a href="//fixture.example/a">outside</a>',$port)!==[$port.'?q=1'])
 throw new RuntimeException('PROJECT_GRAPH_PORT');
foreach(['http://fixture.example/','https://fixture.example:8443/','https://outside.example/'] as $foreign){
 try{TrustedInternalLinks::extract($page['html'],$requested,$foreign);throw new RuntimeException('FOREIGN_DOCUMENT_ACCEPTED');}
 catch(InvalidArgumentException $e){if($e->getMessage()!=='CROSS_ORIGIN_CAPTURE')throw $e;}
}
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
