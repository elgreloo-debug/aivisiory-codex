<?php
declare(strict_types=1);
namespace AIVisiory\Crawl;
require_once __DIR__.'/SafeHttpTransport.php';require_once __DIR__.'/UrlReference.php';require_once __DIR__.'/RobotsPolicy.php';
use AIVisiory\Security\SafeUrlPolicy;
/** Bounded technical capture, not a crawler. Every hop is validated before transport is invoked. */
final class HttpInspector {
 private HttpTransport $transport;
 public function __construct(?HttpTransport $transport=null){$this->transport=$transport??new SafeHttpTransport();}
 public function chain(string $url,int $maxBytes=1048576,int $maxRedirects=5,?float $deadline=null,bool $sameOriginOnly=false):array {
  if($maxRedirects<0||$maxRedirects>5||$maxBytes<1||$maxBytes>2097152)throw new \InvalidArgumentException('INVALID_CAPTURE_BUDGET');
  $deadline??=microtime(true)+20;$url=UrlReference::absolute($url);$origin=UrlReference::origin($url);$seen=[];$hops=[];$response=null;
  while(true){
   if(isset($seen[$url]))return ['state'=>'LOOP','hops'=>$hops,'response'=>$response];$seen[$url]=true;
   SafeUrlPolicy::parse($url);$remaining=(int)floor(($deadline-microtime(true))*1000);if($remaining<1)throw new \RuntimeException('HTTP_CAPTURE_DEADLINE');
   $response=$this->transport->get($url,$maxBytes,min(6000,$remaining));
   if(($response['url']??null)!==$url||!is_int($response['status']??null)||$response['status']<100||$response['status']>599||!is_array($response['headers']??null)||!is_string($response['body']??null)||strlen($response['body'])>$maxBytes)throw new \RuntimeException('HTTP_TRANSPORT_CONTRACT');
   foreach($response['headers'] as $name=>$values){if(!is_string($name)||!is_array($values)||!array_is_list($values))throw new \RuntimeException('HTTP_TRANSPORT_CONTRACT');foreach($values as $value)if(!is_string($value))throw new \RuntimeException('HTTP_TRANSPORT_CONTRACT');}
   $hops[]=['url'=>$url,'status'=>$response['status']];
   if(!in_array($response['status'],[301,302,303,307,308],true))return ['state'=>'COMPLETE','hops'=>$hops,'response'=>$response];
   $locations=$response['headers']['location']??[];if(count($locations)!==1||!is_string($locations[0])||$locations[0]==='')return ['state'=>'INVALID_LOCATION','hops'=>$hops,'response'=>$response];
   $next=UrlReference::resolve($url,$locations[0]);$hops[array_key_last($hops)]['location']=$next;
   if(isset($seen[$next]))return ['state'=>'LOOP','hops'=>$hops,'response'=>$response];
   if(count($hops)>$maxRedirects)return ['state'=>'REDIRECT_LIMIT','hops'=>$hops,'response'=>$response];
   SafeUrlPolicy::parse($next);if($sameOriginOnly&&UrlReference::origin($next)!==$origin)return ['state'=>'CROSS_ORIGIN_BLOCKED','hops'=>$hops,'response'=>$response];$url=$next;
  }
 }
 public function capture(string $url):array {
  $url=UrlReference::absolute($url);SafeUrlPolicy::parse($url);$deadline=microtime(true)+20;$origin=UrlReference::origin($url);
  $out=['version'=>'http-capture-v273','target_url'=>$url,'source'=>$this->transport instanceof SafeHttpTransport?'NETWORK_HTTP':'CONTROLLED_HTTP_TEST','page'=>null,'robots'=>null,'sitemap'=>null,'errors'=>[]];
  try{$out['page']=$this->chain($url,1048576,5,$deadline,true);}catch(\Throwable $e){$out['errors']['page']=self::error($e);}
  try{$out['robots']=$this->chain($origin.'/robots.txt',524288,5,$deadline,true);}catch(\Throwable $e){$out['errors']['robots']=self::error($e);}
  $sitemap=$origin.'/sitemap.xml';$rr=$out['robots']['response']??null;
  if($rr&&($out['robots']['state']??null)==='COMPLETE'){
   try{$policy=RobotsPolicy::evaluate($rr['body'],$url,'Googlebot',$rr['status']);foreach($policy['sitemaps'] as $candidate)if(UrlReference::origin($candidate)===$origin){$sitemap=$candidate;break;}}catch(\Throwable $e){$out['errors']['robots_parse']=self::error($e);}
  }
  try{$out['sitemap']=$this->chain($sitemap,1048576,5,$deadline,true);}catch(\Throwable $e){$out['errors']['sitemap']=self::error($e);}
  return $out;
 }
 private static function error(\Throwable $e):string {
  return in_array($e->getMessage(),['HTTP_TIMEOUT','HTTP_DNS_ERROR','HTTP_TLS_ERROR','HTTP_RESPONSE_LIMIT','HTTP_CAPTURE_DEADLINE','HTTP_UNSUPPORTED_ENCODING','HTTP_TRANSPORT_CONTRACT','ROBOTS_RULE_LIMIT','ROBOTS_MATCH_LIMIT'],true)?$e->getMessage():'CAPTURE_FAILED';
 }
}
