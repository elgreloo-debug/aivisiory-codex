<?php
declare(strict_types=1);
namespace AIVisiory\Http;
/** Retries are opt-in for read-only operations. Never replay an uncertain token/payment mutation. */
final class BoundedRetry {
 public static function retryAfterMs(?string $value,int $now):?int {
  if($value===null)return null;$value=trim($value);if(preg_match('/^[0-9]{1,8}$/D',$value))return (int)$value*1000;
  $date=\DateTimeImmutable::createFromFormat('!D, d M Y H:i:s \G\M\T',$value,new \DateTimeZone('UTC'));
  if(!$date||$date->format('D, d M Y H:i:s \G\M\T')!==$value)return null;return max(0,$date->getTimestamp()-$now)*1000;
 }
 public static function run(callable $attempt,bool $readOnly,?callable $wait=null,?callable $clock=null,int $maxAttempts=3,int $budgetMs=60000):array {
  if($maxAttempts<1||$maxAttempts>5||$budgetMs<1||$budgetMs>60000)throw new \InvalidArgumentException('INVALID_RETRY_BUDGET');
  $wait??=static fn(int $ms)=>usleep($ms*1000);$clock??=static fn()=>hrtime(true)/1000000;$start=$clock();$last=[];
  for($n=1;$n<=$maxAttempts;$n++){
   $remaining=$budgetMs-($clock()-$start);if($remaining<1)break;
   $last=$attempt((int)$remaining);$last['attempts']=$n;
   $status=$last['http_status']??0;$retry=in_array($status,[429,500,502,503,504],true)||$status===0;
   if(($last['ok']??false)&&$status>=200&&$status<300||!$readOnly||!$retry||!empty($last['overflow'])||$n===$maxAttempts)return $last;
   $requested=self::retryAfterMs($last['retry_after']??null,time());$delay=$requested??min(2000,200*(2**($n-1))+random_int(0,100));
   $remaining=$budgetMs-($clock()-$start);if($delay>10000||$delay+1>=$remaining){$last['retry_deferred']=true;return $last;}$wait($delay);
  }
  return $last+['ok'=>false,'http_status'=>0,'attempts'=>0,'retry_deferred'=>true];
 }
}
