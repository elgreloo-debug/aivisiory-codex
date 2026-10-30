<?php
declare(strict_types=1);
namespace AIVisiory\Crawl;
require_once __DIR__.'/HttpTransport.php';require_once __DIR__.'/../SafeUrlPolicy.php';
use AIVisiory\Security\SafeUrlPolicy;
/** Production transport. No credentials, cookies, proxies, unsafe DNS answers or automatic redirects. */
final class SafeHttpTransport implements HttpTransport {
 public function get(string $url,int $maxBytes,int $timeoutMs):array {
  if($maxBytes<1||$maxBytes>2097152||$timeoutMs<1||$timeoutMs>20000)throw new \InvalidArgumentException('INVALID_HTTP_BUDGET');
  $parts=SafeUrlPolicy::parse($url);
  $records=@dns_get_record($parts['host'],DNS_A|DNS_AAAA);$addresses=[];foreach($records?:[] as $r){$ip=$r['ip']??$r['ipv6']??null;if(is_string($ip))$addresses[]=$ip;}
  $ips=SafeUrlPolicy::verifyAddresses($addresses);$ip=$ips[0];$headers=[];$body='';$headerBytes=0;$overflow=false;
  $ch=curl_init($url);if($ch===false)throw new \RuntimeException('HTTP_INIT_FAILED');
  curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_RETURNTRANSFER=>false,
   CURLOPT_CONNECTTIMEOUT_MS=>min(3000,$timeoutMs),CURLOPT_TIMEOUT_MS=>$timeoutMs,CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,
   CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_USERAGENT=>'AIVisioryPageCheck/1.0',
   CURLOPT_HTTPHEADER=>['Accept: text/html, application/xml, text/xml, text/plain','Accept-Encoding: identity'],
   CURLOPT_RESOLVE=>[$parts['host'].':'.$parts['port'].':'.(str_contains($ip,':')?'['.$ip.']':$ip)],
   CURLOPT_HEADERFUNCTION=>static function($ch,string $line)use(&$headers,&$headerBytes,&$overflow):int {
    $headerBytes+=strlen($line);if($headerBytes>16384){$overflow=true;return 0;}
    if(preg_match('~^HTTP/\S+\s+\d{3}~',$line)){$headers=[];return strlen($line);}
    if(str_contains($line,':')){[$name,$value]=explode(':',$line,2);$name=strtolower(trim($name));if(in_array($name,['content-type','content-encoding','location','x-robots-tag','cache-control'],true))$headers[$name][]=trim($value);}
    return strlen($line);
   },
   CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$body,$maxBytes,&$overflow):int {if(strlen($body)+strlen($chunk)>$maxBytes){$overflow=true;return 0;}$body.=$chunk;return strlen($chunk);},
  ]);
  try{$ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$actual=(string)curl_getinfo($ch,CURLINFO_PRIMARY_IP);$ttfb=(float)curl_getinfo($ch,CURLINFO_STARTTRANSFER_TIME)*1000;$time=(float)curl_getinfo($ch,CURLINFO_TOTAL_TIME)*1000;$error=curl_errno($ch);}finally{curl_close($ch);}
  if($overflow)throw new \RuntimeException('HTTP_RESPONSE_LIMIT');
  if($ok===false)throw new \RuntimeException(match($error){6=>'HTTP_DNS_ERROR',28=>'HTTP_TIMEOUT',35,51,58,60=>'HTTP_TLS_ERROR',default=>'HTTP_NETWORK_ERROR'});
  if(@inet_pton($actual)!==@inet_pton($ip))throw new \RuntimeException('HTTP_PEER_MISMATCH');
  if(isset($headers['content-encoding'])&&array_filter($headers['content-encoding'],static fn($v)=>strtolower($v)!=='identity'))throw new \RuntimeException('HTTP_UNSUPPORTED_ENCODING');
  if($status<100||$status>599)throw new \RuntimeException('INVALID_HTTP_STATUS');
  return ['url'=>$url,'status'=>$status,'headers'=>$headers,'body'=>$body,'fetched_at'=>gmdate('Y-m-d\TH:i:s\Z'),'ttfb_ms'=>(int)round($ttfb),'response_ms'=>(int)ceil($time)];
 }
}
