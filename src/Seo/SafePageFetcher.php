<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/../Crawl/HttpInspector.php';
use AIVisiory\Crawl\HttpInspector;

/** Bounded, same-origin page capture using the shared pinned-DNS HTTP transport. */
final class SafePageFetcher {
 public static function fetch(string $url):array {
  if(!function_exists('curl_init'))throw new \RuntimeException('CURL_REQUIRED');
  $chain=(new HttpInspector())->chain($url,2097152,5,microtime(true)+20,true);
  $capture=self::fromCapture($chain,$url);
  $capture['http_capture']['observed_at']=gmdate('Y-m-d\TH:i:s\Z');
  return $capture;
 }

 /** Convert an inspector capture into the page-check contract; also used by offline tests. */
 public static function fromCapture(array $chain,string $requestedUrl):array {
  if(($chain['state']??null)!=='COMPLETE'){
   $code=match($chain['state']??null){'LOOP'=>'HTTP_REDIRECT_LOOP','REDIRECT_LIMIT'=>'HTTP_REDIRECT_LIMIT','INVALID_LOCATION'=>'HTTP_INVALID_REDIRECT','CROSS_ORIGIN_BLOCKED'=>'HTTP_CROSS_ORIGIN_REDIRECT',default=>'HTTP_CAPTURE_FAILED'};
   throw new \RuntimeException($code);
  }
  $response=$chain['response']??null;$hops=$chain['hops']??null;
  if(!is_array($response)||!is_array($hops)||!array_is_list($hops)||count($hops)<1||count($hops)>6)throw new \RuntimeException('HTTP_CAPTURE_CONTRACT');
  $status=$response['status']??null;$headers=$response['headers']??null;$body=$response['body']??null;
  if(!is_int($status)||!is_array($headers)||!is_string($body)||strlen($body)>2097152)throw new \RuntimeException('HTTP_CAPTURE_CONTRACT');
  $types=$headers['content-type']??[];
  if(!is_array($types)||count($types)!==1||!is_string($types[0]))throw new \RuntimeException('HTTP_CONTENT_TYPE_MISSING');
  $type=$types[0];
  if($status<200||$status>=300)throw new \RuntimeException('HTTP_STATUS_'.$status);
  if(!preg_match('~^(text/html|application/xhtml\+xml)(?:\s*;|$)~i',$type))throw new \RuntimeException('NON_HTML_CONTENT');
  $responses=[];
  foreach($hops as $index=>$hop){
   if(!is_array($hop)||!is_string($hop['url']??null)||!is_int($hop['status']??null))throw new \RuntimeException('HTTP_CAPTURE_CONTRACT');
   $hopHeaders=[];
   if(isset($hop['location']))$hopHeaders['location']=[(string)$hop['location']];
   if($index===array_key_last($hops))foreach(['content-type','x-robots-tag','location'] as $name)if(isset($headers[$name]))$hopHeaders[$name]=$headers[$name];
   $entry=['url'=>$hop['url'],'status'=>$hop['status'],'headers'=>$hopHeaders];
   if($index===array_key_last($hops)){$entry['ttfb_ms']=(float)($response['ttfb_ms']??0);$entry['duration_ms']=(float)($response['response_ms']??0);}
   $responses[]=$entry;
  }
  return ['html'=>$body,'status'=>$status,'content_type'=>$type,'effective_url'=>(string)($response['url']??''),
   'http_capture'=>['source'=>'HTTP_CAPTURE','requested_url'=>$requestedUrl,'responses'=>$responses]];
 }
}
