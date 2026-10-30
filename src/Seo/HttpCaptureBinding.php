<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
require_once __DIR__.'/../Crawl/UrlReference.php';
use AIVisiory\Crawl\UrlReference;

/** Prevent accidental association of another request's HTTP evidence with a page report. */
final class HttpCaptureBinding {
 public static function assertMatches(array $capture, string $analyzedUrl, int $httpStatus): void {
  if (($capture['source'] ?? null) !== 'HTTP_CAPTURE') throw new \InvalidArgumentException('HTTP_CAPTURE_REQUIRED');
  $responses=$capture['responses']??null;
  if (!is_array($responses) || !array_is_list($responses) || count($responses)<1 || count($responses)>20) throw new \InvalidArgumentException('INVALID_RESPONSE_CHAIN');
  $last=$responses[count($responses)-1];
  if (!is_array($last) || !is_int($last['status']??null) || !is_string($last['url']??null)) throw new \InvalidArgumentException('INVALID_TERMINAL_RESPONSE');
  if ($last['status']!==$httpStatus) throw new \DomainException('HTTP_CAPTURE_STATUS_MISMATCH');
  $requested=$capture['requested_url']??null;
  if($requested!==null){
   if(!is_string($requested)||self::normalize($requested)!==self::normalize($analyzedUrl)||self::normalize($responses[0]['url']??'')!==self::normalize($requested))throw new \DomainException('HTTP_CAPTURE_REQUEST_MISMATCH');
  }elseif(self::normalize($last['url'])!==self::normalize($analyzedUrl))throw new \DomainException('HTTP_CAPTURE_URL_MISMATCH');
  foreach($responses as $index=>$response){
   if(!is_array($response)||!is_string($response['url']??null)||!is_int($response['status']??null))throw new \InvalidArgumentException('INVALID_RESPONSE_HOP');
   if($index===count($responses)-1)continue;
   if(!in_array($response['status'],[301,302,303,307,308],true))throw new \DomainException('HTTP_CAPTURE_CHAIN_GAP');
   $headers=$response['headers']??[];$location=$headers['location']??$headers['Location']??null;
   if(is_array($location))$location=count($location)===1?$location[0]:null;
   if(!is_string($location)||trim($location)==='')throw new \DomainException('HTTP_CAPTURE_LOCATION_MISSING');
   $next=UrlReference::resolve($response['url'],$location);
   if(self::normalize($next)!==self::normalize($responses[$index+1]['url']??''))throw new \DomainException('HTTP_CAPTURE_REDIRECT_MISMATCH');
  }
 }
 private static function normalize(string $url):string {
  $p=parse_url($url);
  if (!is_array($p) || !in_array(strtolower((string)($p['scheme']??'')),['http','https'],true) || empty($p['host']) || isset($p['user']) || isset($p['pass'])) throw new \InvalidArgumentException('INVALID_CAPTURE_URL');
  $scheme=strtolower($p['scheme']);$host=strtolower($p['host']);
  $port=isset($p['port']) && !(($scheme==='https'&&$p['port']===443)||($scheme==='http'&&$p['port']===80))?':'.$p['port']:'';
  return $scheme.'://'.$host.$port.($p['path']??'/').(isset($p['query'])?'?'.$p['query']:'');
 }
}
