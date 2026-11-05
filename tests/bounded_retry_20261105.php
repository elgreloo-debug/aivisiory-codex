<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Http/BoundedRetry.php';use AIVisiory\Http\BoundedRetry as R;
$n=0;function br(bool $v,string $s):void{global $n;if(!$v)throw new RuntimeException($s);$n++;}
foreach([429,500,502,503,504,0] as $status){$calls=0;$time=0;$waits=[];$result=R::run(function($remaining)use(&$calls,&$time,$status){$calls++;$time+=10;return ['ok'=>$calls===3,'http_status'=>$calls===3?200:$status];},true,function($ms)use(&$time,&$waits){$time+=$ms;$waits[]=$ms;},function()use(&$time){return $time;});br($result['http_status']===200&&$calls===3&&count($waits)===2,'read-only retry '.$status);}
foreach([400,401,403,404] as $status){$calls=0;R::run(function()use(&$calls,$status){$calls++;return ['ok'=>false,'http_status'=>$status];},true,fn()=>null);br($calls===1,'no permanent-error retry');}
$calls=0;R::run(function()use(&$calls){$calls++;return ['ok'=>false,'http_status'=>503];},false,fn()=>null);br($calls===1,'no mutation replay');
$calls=0;$r=R::run(function()use(&$calls){$calls++;return ['ok'=>false,'http_status'=>429,'retry_after'=>'60'];},true,fn()=>throw new RuntimeException('unexpected wait'));br($calls===1&&$r['retry_deferred'],'never retry sooner than provider delay');
$r=R::run(fn()=>['ok'=>false,'http_status'=>503,'overflow'=>true],true,fn()=>throw new RuntimeException('overflow retry'));br($r['attempts']===1,'oversized response not retried');
br(R::retryAfterMs('2',0)===2000,'seconds');br(R::retryAfterMs('Thu, 01 Jan 1970 00:00:02 GMT',0)===2000,'HTTP date');br(R::retryAfterMs('nonsense',0)===null,'invalid delay');
echo "PASS $n bounded read-only retry assertions\n";
