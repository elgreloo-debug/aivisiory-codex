<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/TopUpGateway.php';

/** No public credit endpoint. Completion accepts only a trusted adapter's verified capture. */
final class WalletTopUpRepository {
 public static function amount(mixed $value): int {
  if(!is_string($value)||!preg_match('/^(0|[1-9][0-9]{0,6})(?:\.([0-9]{1,2}))?$/D',$value,$m))throw new \InvalidArgumentException('INVALID_TOPUP_AMOUNT');
  $cents=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
  if($cents<1000||$cents>100000000)throw new \InvalidArgumentException('INVALID_TOPUP_AMOUNT');
  return $cents;
 }
 private static function one(\PDO $db,string $sql,array $args): ?array {
  $q=$db->prepare($sql);$q->execute($args);return $q->fetch(\PDO::FETCH_ASSOC)?:null;
 }
 private static function transaction(\PDO $db,callable $fn): array {
  if($db->inTransaction())throw new \DomainException('NESTED_WALLET_TRANSACTION');
  $db->beginTransaction();try{$r=$fn();$db->commit();return $r;}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function create(\PDO $db,int $userId,int $amount,string $key): array {
  if($userId<1||$amount<1000||$amount>100000000||!preg_match('/^[A-Za-z0-9:_-]{16,128}$/D',$key))throw new \InvalidArgumentException('INVALID_TOPUP');
  return self::transaction($db,static function()use($db,$userId,$amount,$key){
   $q=$db->prepare("INSERT INTO wallet_accounts(user_id,currency) SELECT id,'USD' FROM users WHERE id=? ON DUPLICATE KEY UPDATE user_id=VALUES(user_id)");$q->execute([$userId]);
   $w=self::one($db,"SELECT id FROM wallet_accounts WHERE user_id=? AND currency='USD' FOR UPDATE",[$userId]);
   if(!$w)throw new \DomainException('WALLET_NOT_FOUND');
   $old=self::one($db,'SELECT id,amount_cents,state FROM wallet_topups WHERE wallet_id=? AND idempotency_key=?',[$w['id'],$key]);
   if($old){if((int)$old['amount_cents']!==$amount)throw new \DomainException('IDEMPOTENCY_CONFLICT');return ['id'=>(int)$old['id'],'state'=>$old['state'],'replayed'=>true];}
   $q=$db->prepare('INSERT INTO wallet_topups(wallet_id,idempotency_key,amount_cents) VALUES(?,?,?)');$q->execute([$w['id'],$key,$amount]);
   return ['id'=>(int)$db->lastInsertId(),'state'=>'PENDING','replayed'=>false];
  });
 }
 /** Called by a future server-side order adapter after creating an order for this exact intent. */
 public static function attachOrder(\PDO $db,int $userId,int $id,string $order): void {
  if(!preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$order))throw new \InvalidArgumentException('INVALID_PAYMENT_ORDER');
  self::transaction($db,static function()use($db,$userId,$id,$order){
   $w=self::one($db,"SELECT id FROM wallet_accounts WHERE user_id=? AND currency='USD' FOR UPDATE",[$userId]);
   $t=$w?self::one($db,'SELECT * FROM wallet_topups WHERE id=? AND wallet_id=? FOR UPDATE',[$id,$w['id']]):null;
   if(!$t)throw new \DomainException('TOPUP_NOT_FOUND');
   if($t['provider_order_id']===$order)return [];
   if($t['state']!=='PENDING'||$t['provider_order_id']!==null)throw new \DomainException('PAYMENT_ORDER_CONFLICT');
   $db->prepare('UPDATE wallet_topups SET provider_order_id=? WHERE id=?')->execute([$order,$id]);return [];
  });
 }
 public static function complete(\PDO $db,int $userId,int $id,TopUpGateway $gateway,?string $expectedCapture=null): array {
  if($db->inTransaction())throw new \DomainException('NESTED_WALLET_TRANSACTION');
  $t=self::one($db,'SELECT t.* FROM wallet_topups t JOIN wallet_accounts w ON w.id=t.wallet_id WHERE t.id=? AND w.user_id=?',[$id,$userId]);
  if(!$t)throw new \DomainException('TOPUP_NOT_FOUND');
  if(!is_string($t['provider_order_id']))throw new \DomainException('PAYMENT_ORDER_REQUIRED');
  // Provider access, when explicitly enabled in a future adapter, happens outside DB locks.
  $r=$gateway->capturedPayment($t['provider_order_id']);
  if(($r['status']??null)!=='COMPLETED'||($r['currency']??null)!=='USD'||($r['order_id']??null)!==$t['provider_order_id']||($r['amount_cents']??null)!==(int)$t['amount_cents']||!is_string($r['capture_id']??null)||!preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$r['capture_id']))throw new \DomainException('PAYMENT_RECEIPT_MISMATCH');
  if($expectedCapture!==null&&$r['capture_id']!==$expectedCapture)throw new \DomainException('INVALID_CAPTURE');
  return self::transaction($db,static function()use($db,$userId,$id,$r){
   $w=self::one($db,"SELECT id,available_cents FROM wallet_accounts WHERE user_id=? AND currency='USD' FOR UPDATE",[$userId]);
   $t=$w?self::one($db,'SELECT * FROM wallet_topups WHERE id=? AND wallet_id=? FOR UPDATE',[$id,$w['id']]):null;
   if(!$t)throw new \DomainException('TOPUP_NOT_FOUND');
   if($r['order_id']!==$t['provider_order_id']||$r['amount_cents']!==(int)$t['amount_cents'])throw new \DomainException('PAYMENT_RECEIPT_MISMATCH');
   if($t['state']==='COMPLETED'){
    if($t['provider_capture_id']!==$r['capture_id'])throw new \DomainException('PAYMENT_CAPTURE_CONFLICT');
    return ['id'=>$id,'state'=>'COMPLETED','replayed'=>true];
   }
   if((int)$w['available_cents']>PHP_INT_MAX-$r['amount_cents'])throw new \DomainException('WALLET_OVERFLOW');
   // The globally unique capture ID prevents cross-wallet/cross-intent duplicate credit.
   $db->prepare("UPDATE wallet_topups SET state='COMPLETED',provider_capture_id=?,completed_at=UTC_TIMESTAMP() WHERE id=?")->execute([$r['capture_id'],$id]);
   $db->prepare('UPDATE wallet_accounts SET available_cents=available_cents+?,version=version+1 WHERE id=?')->execute([$r['amount_cents'],$w['id']]);
   $db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference) VALUES(?,?,'TOPUP',?,0,?)")->execute([$w['id'],'topup:'.$id,$r['amount_cents'],$r['capture_id']]);
   return ['id'=>$id,'state'=>'COMPLETED','replayed'=>false];
  });
 }

 /** Called inside the verified webhook transaction. Lock the original wallet before computing the delta. */
 public static function applyProviderReturn(\PDO $db,int $topup,string $capture,int $total,bool $live):bool {
  $test=getenv('AIVISIORY_ENV')==='test'&&getenv('AIVISIORY_DISPOSABLE_DB')==='YES'
      &&$db->query('SELECT DATABASE()')->fetchColumn()==='aivisiory_integration_test'&&(!$live||PHP_SAPI==='cli');
  if(!$db->inTransaction()||(!$test&&(!$live||!PayPalLiveWebhook::enabled($db))))throw new \DomainException('RETURN_DISABLED');
  $row=self::one($db,"SELECT t.id,t.idempotency_key,t.provider_capture_id,t.wallet_id,t.amount_cents,w.available_cents
    FROM wallet_topups t JOIN wallet_accounts w ON t.wallet_id=w.id
    WHERE t.id=? AND t.provider_capture_id=? AND t.state='COMPLETED' AND w.currency='USD' AND t.currency='USD' FOR UPDATE",[$topup,$capture]);
  if(!$row||str_starts_with($row['idempotency_key'],'live:')!==$live||$total<1||$total>(int)$row['amount_cents'])throw new \DomainException('INVALID_RETURN');
  $available=$row['available_cents'];
  $q=$db->prepare("SELECT COALESCE(-SUM(available_delta_cents),0) FROM wallet_ledger
      WHERE wallet_id=? AND event_type='TOPUP_RETURN' AND external_reference=?");
  $q->execute([$row['wallet_id'],$row['provider_capture_id']]);
  $delta=$total-(int)$q->fetchColumn();
  if($delta>(int)$available)return false;
  elseif($delta>0){
      $db->prepare('UPDATE wallet_accounts SET available_cents=available_cents-?,version=version+1 WHERE id=?')
          ->execute([$delta,$row['wallet_id']]);
      $db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference)
          VALUES(?,?,'TOPUP_RETURN',?,0,?)")->execute([$row['wallet_id'],'return:'.$row['id'].':'.$total,-$delta,$row['provider_capture_id']]);
  }
  return true;
 }
}
