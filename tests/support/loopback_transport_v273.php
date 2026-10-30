<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Crawl/HttpTransport.php';
/** Test-only routing. Never loaded by public application or production transport. */
final class LoopbackTransport273 implements \AIVisiory\Crawl\HttpTransport {
 public array $calls=[];
 public function __construct(private int $port,private string $host='fixture.example'){}
 public function get(string $url,int $maxBytes,int $timeoutMs):array {
  if(parse_url($url,PHP_URL_HOST)!==$this->host)throw new RuntimeException('TEST_HOST_REJECTED');
  $path=parse_url($url,PHP_URL_PATH)?:'/';$this->calls[]=$path;$headers=[];$body='';$overflow=false;
  $ch=curl_init('http://127.0.0.1:'.$this->port.$path);
  curl_setopt_array($ch,[CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT_MS=>min(250,$timeoutMs),CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$headers){if(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$headers[strtolower(trim($k))][]=trim($v);}return strlen($line);},CURLOPT_WRITEFUNCTION=>static function($ch,$chunk)use(&$body,$overflow,$maxBytes){if(strlen($body)+strlen($chunk)>$maxBytes)return 0;$body.=$chunk;return strlen($chunk);}]);
  $success=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$errno=curl_errno($ch);curl_close($ch);
  if($success===false)throw new RuntimeException($errno===CURLE_OPERATION_TIMEDOUT?'HTTP_TIMEOUT':'HTTP_RESPONSE_LIMIT');
  return ['url'=>$url,'status'=>$status,'headers'=>$headers,'body'=>$body,'fetched_at'=>gmdate('Y-m-d\TH:i:s\Z')];
 }
}
