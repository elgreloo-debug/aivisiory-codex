<?php
declare(strict_types=1);
namespace AIVisiory\Http;
/** Limit bytes during transfer, not after an unbounded response has entered memory. */
final class BoundedResponse {
 public static function execute(\CurlHandle $handle,int $maxBytes=2097152):array {
  if($maxBytes<1||$maxBytes>16777216)throw new \InvalidArgumentException('INVALID_RESPONSE_LIMIT');
  $body='';$overflow=false;$retryAfter=null;$headerBytes=0;
  curl_setopt($handle,CURLOPT_HEADERFUNCTION,static function($curl,string $line)use(&$retryAfter,&$headerBytes):int{$headerBytes+=strlen($line);if($headerBytes>65536)return 0;if(str_starts_with($line,'HTTP/'))$retryAfter=null;elseif(strncasecmp($line,'Retry-After:',12)===0)$retryAfter=trim(substr($line,12));return strlen($line);});
  curl_setopt($handle,CURLOPT_RETURNTRANSFER,false);
  curl_setopt($handle,CURLOPT_WRITEFUNCTION,static function($curl,string $chunk)use(&$body,&$overflow,$maxBytes):int{
   if(strlen($body)+strlen($chunk)>$maxBytes){$overflow=true;return 0;}
   $body.=$chunk;return strlen($chunk);
  });
  $ok=curl_exec($handle);
  return ['ok'=>$ok!==false&&!$overflow,'body'=>$body,'overflow'=>$overflow,'retry_after'=>$retryAfter,'http_status'=>(int)curl_getinfo($handle,CURLINFO_HTTP_CODE)];
 }
}
