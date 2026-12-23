<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/TargetMarginPolicy.php';
/** Preview-only. DEMO inputs never authorize charging or running jobs. */
final class DemoQuote {
 public static function catalogue(string $file):array {
  $data=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
  if(($data['status']??null)!=='DEMO'||($data['currency']??null)!=='USD'||!is_array($data['services']??null))throw new \RuntimeException('INVALID_CATALOGUE');
  return $data;
 }
 public static function validateSelection(array $selected):void {
  if(!$selected||count($selected)>35)throw new \InvalidArgumentException('INVALID_SERVICES');
  foreach($selected as $id)if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$id))
   throw new \InvalidArgumentException('INVALID_SERVICES');
  if(count($selected)!==count(array_unique($selected)))throw new \InvalidArgumentException('INVALID_SERVICES');
 }
 public static function calculate(int $urlCount,array $selected,array $catalogue,array $overrides=[]):array {
  if($urlCount<1||$urlCount>10000)throw new \InvalidArgumentException('INVALID_URL_COUNT');
  self::validateSelection($selected);
  if(($catalogue['status']??null)!=='DEMO'||($catalogue['currency']??null)!=='USD')
   throw new \InvalidArgumentException('INVALID_CATALOGUE');
  $margin=$catalogue['margin_bps']??null;
  if(!is_int($margin)||$margin<0||$margin>=10000)throw new \InvalidArgumentException('INVALID_MARGIN');
  $items=[];$total=0;
  foreach($selected as $id){
   if(!isset($catalogue['services'][$id]))throw new \InvalidArgumentException('UNKNOWN_SERVICE');
   $row=$catalogue['services'][$id];
   if(!is_array($row)||!in_array($row['per']??null,['url','project'],true)||!is_string($row['name']??null))
    throw new \InvalidArgumentException('INVALID_SERVICE_ROW');
   $enabled=$overrides[$id]['enabled']??$row['enabled'];
   $micro=$overrides[$id]['cost_microusd']??$row['cost_microusd'];
   if($enabled!==true && $enabled!==1)throw new \DomainException('SERVICE_DISABLED');
   if(!is_int($micro)||$micro<0||$micro>100000000)throw new \InvalidArgumentException('INVALID_COST');
   $units=$row['per']==='url'?$urlCount:1;
   if($units>intdiv(PHP_INT_MAX,max(1,$micro)))throw new \OverflowException('COST_OVERFLOW');
   $line=$units*$micro;
   if($total>PHP_INT_MAX-$line)throw new \OverflowException('COST_OVERFLOW');
   $total+=$line;
   $items[]=['service_id'=>$id,'name'=>$row['name'],'per'=>$row['per'],'units'=>$units,'unit_cost_microusd'=>$micro,'estimated_cost_microusd'=>$line,'source'=>'DEMO'];
  }
  $marginAudit=TargetMarginPolicy::demoAtTarget($total,$margin);
  $priceCents=$marginAudit['client_price_cents'];
  return ['status'=>'DEMO_NOT_PAYABLE','currency'=>'USD','url_count'=>$urlCount,'items'=>$items,'estimated_cost_microusd'=>$total,'estimated_price_cents'=>$priceCents,'target_margin_bps'=>$margin,'margin_audit'=>$marginAudit,'can_confirm'=>false,'can_reserve'=>false,'can_charge'=>false,'provider_balances'=>null,'provider_token_quotas'=>null];
 }
 public static function overrides(\PDO $db,int $tenant,array $selected):array {
  if(!$selected)return [];self::validateSelection($selected);
  $params=['tenant'=>$tenant];$holders=[];
  foreach(array_values($selected) as $i=>$id){$k='s'.$i;$holders[]=':'.$k;$params[$k]=$id;}
  $sql='SELECT service_id,cost_microusd,enabled FROM demo_service_prices WHERE tenant_id=:tenant AND service_id IN ('.implode(',',$holders).')';
  $stmt=$db->prepare($sql);$stmt->execute($params);$rows=[];
  foreach($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r)$rows[$r['service_id']]=['cost_microusd'=>(int)$r['cost_microusd'],'enabled'=>(int)$r['enabled']];
  return $rows;
 }
}
