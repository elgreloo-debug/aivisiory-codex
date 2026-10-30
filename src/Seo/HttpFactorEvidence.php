<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

require_once __DIR__.'/../Crawl/UrlReference.php';
/** Conservative observations from a supplied HTTP capture; no live-source certification. */
final class HttpFactorEvidence {
 public const VERSION = 'http-factor-evidence-v518';
 public static function fromCapture(array $capture): array {
  if (($capture['source'] ?? null) !== 'HTTP_CAPTURE') throw new \InvalidArgumentException('HTTP_CAPTURE_REQUIRED');
  $responses = $capture['responses'] ?? null;
  if (!is_array($responses) || !array_is_list($responses) || count($responses) < 1 || count($responses) > 20) throw new \InvalidArgumentException('INVALID_RESPONSE_CHAIN');
  $statuses=[]; $locations=[]; $urls=[]; $headersByHop=[];
  foreach ($responses as $response) {
   if (!is_array($response) || !is_int($response['status'] ?? null) || $response['status'] < 100 || $response['status'] > 599) throw new \InvalidArgumentException('INVALID_HTTP_STATUS');
   $status=$response['status'];$statuses[]=$status;
   $url=$response['url']??null;
   if (!is_string($url) || !filter_var($url,FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)) throw new \InvalidArgumentException('INVALID_RESPONSE_URL');
   try{$normalized=\AIVisiory\Crawl\UrlReference::absolute($url);}catch(\InvalidArgumentException $e){throw new \InvalidArgumentException('INVALID_RESPONSE_URL');}$urls[]=$normalized;
   $headers=$response['headers']??[];
   if (!is_array($headers)) throw new \InvalidArgumentException('INVALID_HEADERS');
   if(count($headers)>100)throw new \InvalidArgumentException('INVALID_HEADERS');$locationValues=[];
   foreach($headers as $key=>$value){
    if(!is_string($key)||!preg_match("/^[!#$%&'*+.^_`|~0-9a-z-]{1,100}$/iD",$key))throw new \InvalidArgumentException('INVALID_HEADER');
    $values=is_string($value)?[$value]:$value;if(!is_array($values)||!array_is_list($values)||count($values)>20)throw new \InvalidArgumentException('INVALID_HEADER');
    foreach($values as $v)if(!is_string($v)||strlen($v)>8192||preg_match('/[\\x00-\\x1f\\x7f]/',$v)||!preg_match('//u',$v))throw new \InvalidArgumentException('INVALID_HEADER');
    if(strtolower($key)==='location')$locationValues=array_merge($locationValues,$values);
   }
   $location=count($locationValues)===1?trim($locationValues[0]):null;
   foreach(['duration_ms','ttfb_ms'] as $timing)if(isset($response[$timing])&&((!is_int($response[$timing])&&!is_float($response[$timing]))||!is_finite((float)$response[$timing])||$response[$timing]<0||$response[$timing]>3600000))throw new \InvalidArgumentException('INVALID_CAPTURE_TIMING');
   if(isset($response['duration_ms'],$response['ttfb_ms'])&&$response['ttfb_ms']>$response['duration_ms'])throw new \InvalidArgumentException('INCONSISTENT_CAPTURE_TIMING');
   $locations[]=$location;
   $headersByHop[]=$headers;
  }
  $last=$responses[count($responses)-1];$final=$statuses[count($statuses)-1];
  $redirects=count(array_filter($statuses,static fn(int $s):bool=>$s>=300&&$s<400&&$s!==304));
  $items=[];
  $add=static function(string $id,string $status,array $evidence,string $limit)use(&$items):void {
   $items[$id]=['factor_id'=>$id,'status'=>$status,'source'=>'HTTP_CAPTURE','evidence'=>$evidence,'limitation'=>$limit];
  };
  $terminalOk=$final>=200 && $final<300;
  $add('A01',$terminalOk?'OBSERVED':'NEEDS_REVIEW',['final_status'=>$final,'response_count'=>count($statuses),'terminal_success'=>$terminalOk],'Only supplied capture; a successful response does not establish indexability.');
  $errorCount=count(array_filter($statuses,static fn(int $s):bool=>$s>=400));
  $add('A26',$errorCount>0?'NEEDS_REVIEW':'OBSERVED',['final_status'=>$final,'error_response_count'=>$errorCount],'Only captured request chain; no site-wide 4xx/5xx audit.');
  $brokenRedirect=false;$chainMismatch=false;
  foreach($statuses as $i=>$status){
   $redirect=$status>=300&&$status<400&&$status!==304;
   if($redirect){
    if($i===count($statuses)-1||!is_string($locations[$i])||$locations[$i]===''){$brokenRedirect=true;continue;}
    try{$target=\AIVisiory\Crawl\UrlReference::resolve($urls[$i],$locations[$i]);if($target!==$urls[$i+1])$chainMismatch=true;}catch(\InvalidArgumentException $e){$chainMismatch=true;}
   }elseif($i<count($statuses)-1)$chainMismatch=true;
  }
  $add('A08',$redirects>2||$brokenRedirect||$chainMismatch?'NEEDS_REVIEW':'OBSERVED',['redirect_hops'=>$redirects,'status_chain'=>$statuses,'incomplete_redirect'=>$brokenRedirect,'chain_target_mismatch'=>$chainMismatch],'Supplied chain only; every Location must match the next supplied URL.304 is a cache response, not a redirect. No live verification.');
  $normalizedUrls=array_map(static function(string $url):string {
   $parts=parse_url($url);
   $scheme=strtolower((string)($parts['scheme']??''));$host=strtolower((string)($parts['host']??''));
   $port=isset($parts['port'])?':'.$parts['port']:'';
   if (($scheme==='https'&&$port===':443')||($scheme==='http'&&$port===':80'))$port='';
   return $scheme.'://'.$host.$port.($parts['path']??'/').(isset($parts['query'])?'?'.$parts['query']:'');
  },$urls);
  $loop=count(array_unique($normalizedUrls))!==count($normalizedUrls);
  $add('A09',$loop?'NEEDS_REVIEW':'OBSERVED',['repeated_url_in_capture'=>$loop],'Repeated URLs suggest a loop but do not prove the complete redirect behavior.');
  $robots=[];
  foreach (($last['headers']??[]) as $key=>$value) if (strtolower((string)$key)==='x-robots-tag') $robots=array_merge($robots,is_array($value)?$value:[$value]);
  $robots=array_values(array_filter($robots,'is_string'));
  $directives=[];
  foreach ($robots as $header) foreach (explode(',',strtolower($header)) as $directive) {
   $directive=trim($directive);
   if ($directive!=='')$directives[]=$directive;
  }
  $restrictive=[];
  foreach ($directives as $directive) if (preg_match('/(?:^|:)\s*(noindex|none|nosnippet|noarchive|unavailable_after)\b/', $directive))$restrictive[]=$directive;
  $add('A04',$restrictive!==[]?'NEEDS_REVIEW':'OBSERVED',['x_robots_tag_values'=>$robots,'parsed_directives'=>$directives,'potential_restrictions'=>$restrictive],'User-agent-scoped rules and conflicting directives need search-engine-specific interpretation.');
  $duration=$last['duration_ms']??null;
  $validDuration=(is_int($duration)||is_float($duration))&&is_finite((float)$duration)&&$duration>=0;
  $ttfb=$last['ttfb_ms']??null;
  $validTtfb=(is_int($ttfb)||is_float($ttfb))&&is_finite((float)$ttfb)&&$ttfb>=0;
  $add('C04',$validTtfb?'OBSERVED':'NOT_MEASURED',['captured_ttfb_ms'=>$validTtfb?$ttfb:null],'Only instrumented TTFB for the captured request; not CrUX field data.');
  $add('C22',$validDuration?'OBSERVED':'NOT_MEASURED',['captured_response_duration_ms'=>$validDuration?$duration:null],'Single measurement cannot establish stable server response time.');
  return ['version'=>self::VERSION,'source'=>'HTTP_CAPTURE','coverage'=>['evidenced'=>count($items),'canonical_total'=>349,'certified'=>0],'factors'=>$items];
 }
}
