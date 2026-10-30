<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
/** Atomic fixed-window counters in MySQL; all callers must have already passed access checks. */
final class PageCheckLimiter {
 public static function dimensions(int $tenant,int $user,int $url,int $now):array {
  if(min($tenant,$user,$url)<1 || $now<1)throw new \InvalidArgumentException('INVALID_LIMIT_CONTEXT');
  return [
   ['key'=>hash('sha256',"tenant:$tenant"),'start'=>intdiv($now,900)*900,'max'=>12],
   ['key'=>hash('sha256',"user:$tenant:$user"),'start'=>intdiv($now,900)*900,'max'=>6],
   ['key'=>hash('sha256',"url:$tenant:$url"),'start'=>intdiv($now,60)*60,'max'=>1],
  ];
 }
 public static function reserve(\PDO $db,int $tenant,int $user,int $url):void {
  // All three dimensions are reserved atomically. A failed dimension rolls back
  // earlier increments, preventing phantom quota usage.
   $ownTransaction=!$db->inTransaction();
  if($ownTransaction)$db->beginTransaction();
  try {
   foreach(self::dimensions($tenant,$user,$url,time()) as $d){
    $q=$db->prepare('INSERT INTO seo_check_limits (scope_key,window_start,request_count) VALUES (:k,:w,1) ON DUPLICATE KEY UPDATE request_count=IF(request_count < :lim,request_count+1,request_count)');
    $q->execute(['k'=>$d['key'],'w'=>$d['start'],'lim'=>$d['max']]);
    if($q->rowCount()===0)throw new \RuntimeException('SEO_CHECK_RATE_LIMIT');
   }
   if($ownTransaction)$db->commit();
  }catch(\Throwable $e){if($ownTransaction && $db->inTransaction())$db->rollBack();throw $e;}
 }
}
