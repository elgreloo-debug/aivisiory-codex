<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/../Crawl/HttpInspector.php';
use AIVisiory\Crawl\HttpInspector;

/** Bounded, same-origin page capture using the shared pinned-DNS HTTP transport. */
final class SafePageFetcher {
 /** Keep strict HTML-only behavior by default. Page checks opt in to status-only results. */
 public static function fetch(string $url,bool $allowFailure=false,?HttpInspector $inspector=null):array {
  if(!$inspector&&!function_exists('curl_init'))throw new \RuntimeException('CURL_REQUIRED');
  $chain=($inspector??new HttpInspector())->chain($url,2097152,5,microtime(true)+20,true);
  $page=self::fromCapture($chain,$url,$allowFailure);
  $page['http_capture']['observed_at']=$chain['response']['fetched_at']??gmdate('Y-m-d\TH:i:s\Z');
  return $page;
 }

 /** Convert an inspector capture into the page-check contract; also used by offline tests. */
 public static function fromCapture(array $chain,string $requestedUrl,bool $allowFailure=false):array {
  if(($chain['state']??null)!=='COMPLETE'){
   $code=match($chain['state']??null){'LOOP'=>'HTTP_REDIRECT_LOOP','REDIRECT_LIMIT'=>'HTTP_REDIRECT_LIMIT','INVALID_LOCATION'=>'HTTP_INVALID_REDIRECT','CROSS_ORIGIN_BLOCKED'=>'HTTP_CROSS_ORIGIN_REDIRECT',default=>'HTTP_CAPTURE_FAILED'};
   throw new \RuntimeException($code);
  }
  $response=$chain['response']??null;$hops=$chain['hops']??null;
  if(!is_array($response)||!is_array($hops)||!array_is_list($hops)||count($hops)<1||count($hops)>6)throw new \RuntimeException('HTTP_CAPTURE_CONTRACT');
  $status=$response['status']??null;$headers=$response['headers']??null;$body=$response['body']??null;
  if(!is_int($status)||!is_array($headers)||!is_string($body)||strlen($body)>2097152)throw new \RuntimeException('HTTP_CAPTURE_CONTRACT');
  $failure=$allowFailure&&$status>=400&&$status<=599;
  if($failure){
   $last=$hops[array_key_last($hops)];
   if(($last['status']??null)!==$status||($response['url']??null)!==($last['url']??null))throw new \RuntimeException('HTTP_CAPTURE_CONTRACT');
   $body='';$type='';$headers=[];
  }else{
   $types=$headers['content-type']??[];
   if(!is_array($types)||count($types)!==1||!is_string($types[0]))throw new \RuntimeException('HTTP_CONTENT_TYPE_MISSING');
   $type=$types[0];
   if($status<200||$status>=300)throw new \RuntimeException('HTTP_STATUS_'.$status);
   if(!preg_match('~^(text/html|application/xhtml\+xml)(?:\s*;|$)~i',$type))throw new \RuntimeException('NON_HTML_CONTENT');
  }
  $responses=[];
  foreach($hops as $index=>$hop){
   if(!is_array($hop)||!is_string($hop['url']??null)||!is_int($hop['status']??null))throw new \RuntimeException('HTTP_CAPTURE_CONTRACT');
   $hopHeaders=[];
   if(isset($hop['location']))$hopHeaders['location']=[(string)$hop['location']];
   if($index===array_key_last($hops))foreach(['content-type','x-robots-tag','location'] as $name)if(isset($headers[$name]))$hopHeaders[$name]=$headers[$name];
   $entry=['url'=>$hop['url'],'status'=>$hop['status'],'headers'=>$hopHeaders];
   if(!$failure&&$index===array_key_last($hops)){
    // A missing measurement must not become a measured response of zero milliseconds.
    foreach(['ttfb_ms'=>'ttfb_ms','response_ms'=>'duration_ms'] as $key=>$target){
     if(!isset($response[$key]))continue;
     $value=$response[$key];
     if((!is_int($value)&&!is_float($value))||!is_finite($value)||$value<0||$value>3600000)
      throw new \RuntimeException('INVALID_CAPTURE_TIMING');
     $entry[$target]=(float)$value;
    }
   }
   $responses[]=$entry;
  }
  return ['html'=>$body,'status'=>$status,'content_type'=>$type,'effective_url'=>(string)($response['url']??''),
   'http_capture'=>['source'=>'HTTP_CAPTURE','requested_url'=>$requestedUrl,'responses'=>$responses]];
 }
}
