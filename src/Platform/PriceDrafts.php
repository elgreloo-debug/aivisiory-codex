<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
require_once __DIR__.'/PlatformAuth.php';
/** Offline administrative price drafts. No payment, quote or provider execution path. */
final class PriceDrafts {
 public const MIN_TARGET_MARGIN_BPS=7000;
 public static function serviceIds(string $path):array {
  $data=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
  if(!is_array($data))throw new \RuntimeException('INVALID_SERVICE_REGISTRY');
  $ids=[];foreach($data as $service){if(!is_array($service)||!isset($service['id'])||!is_string($service['id'])||!preg_match('/^[a-z][a-z0-9_]{1,63}$/D',$service['id'])||isset($ids[$service['id']]))throw new \RuntimeException('INVALID_SERVICE_REGISTRY');$ids[$service['id']]=true;}return array_keys($ids);
 }
 public static function parseUsd(string $value):int {
  if(!preg_match('/^(0|[1-9][0-9]{0,5})(?:\.([0-9]{1,6}))?$/D',$value,$m))throw new \InvalidArgumentException('INVALID_USD_AMOUNT');
  return (int)$m[1]*1000000+(int)str_pad($m[2]??'',6,'0');
 }
 public static function marginBps(int $cost,int $price):int {
  if($cost<0||$price<1||$price>999999999999||$cost>$price)throw new \InvalidArgumentException('INVALID_PRICE');
  return intdiv(($price-$cost)*10000,$price);
 }
 public static function validate(string $serviceId,string $costUsd,string $priceUsd,array $ids):array {
  if(!in_array($serviceId,$ids,true))throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  $cost=self::parseUsd($costUsd);$price=self::parseUsd($priceUsd);$margin=self::marginBps($cost,$price);
  if($margin<self::MIN_TARGET_MARGIN_BPS)throw new \InvalidArgumentException('TARGET_MARGIN_NOT_MET');
  return ['service_id'=>$serviceId,'cost_micro_usd'=>$cost,'price_micro_usd'=>$price,'target_margin_bps'=>$margin];
 }
 public static function all(\PDO $db):array {
  $rows=$db->query('SELECT service_id,cost_micro_usd,price_micro_usd,target_margin_bps,revision,updated_at FROM platform_service_price_drafts')->fetchAll(\PDO::FETCH_ASSOC);
  $result=[];foreach($rows as $row)$result[$row['service_id']]=$row;return $result;
 }
 public static function save(\PDO $db,array $draft,int $actorId,int $expectedRevision):void {
  if($actorId<1||$expectedRevision<0)throw new \InvalidArgumentException('INVALID_ACTOR_OR_REVISION');
  $serviceId=$draft['service_id']??null;$cost=$draft['cost_micro_usd']??null;$price=$draft['price_micro_usd']??null;$margin=$draft['target_margin_bps']??null;
  if(!is_string($serviceId)||!preg_match('/^[a-z][a-z0-9_]{1,63}$/D',$serviceId)||!is_int($cost)||!is_int($price)||!is_int($margin))throw new \InvalidArgumentException('INVALID_PRICE_DRAFT');
  $calculatedMargin=self::marginBps($cost,$price);
  if($calculatedMargin<self::MIN_TARGET_MARGIN_BPS||$margin!==$calculatedMargin)throw new \InvalidArgumentException('TARGET_MARGIN_NOT_MET');
  $db->beginTransaction();try{
   PlatformAuth::lockOwner($db,$actorId);
   $q=$db->prepare('SELECT revision FROM platform_service_price_drafts WHERE service_id=? FOR UPDATE');$q->execute([$serviceId]);$old=$q->fetchColumn();$revision=$old===false?0:(int)$old;
   if($revision!==$expectedRevision)throw new \RuntimeException('STALE_PRICE_DRAFT');
   if($revision===0){$q=$db->prepare('INSERT INTO platform_service_price_drafts (service_id,cost_micro_usd,price_micro_usd,target_margin_bps,revision,updated_by) VALUES (?,?,?,?,1,?)');$q->execute([$serviceId,$cost,$price,$margin,$actorId]);}
   else {$q=$db->prepare('UPDATE platform_service_price_drafts SET cost_micro_usd=?,price_micro_usd=?,target_margin_bps=?,revision=revision+1,updated_by=? WHERE service_id=? AND revision=?');$q->execute([$cost,$price,$margin,$actorId,$serviceId,$revision]);if($q->rowCount()!==1)throw new \RuntimeException('STALE_PRICE_DRAFT');}
   $q=$db->prepare('INSERT INTO platform_price_draft_audit (service_id,actor_id,old_revision,new_revision) VALUES (?,?,?,?)');$q->execute([$serviceId,$actorId,$revision===0?null:$revision,$revision+1]);$db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
