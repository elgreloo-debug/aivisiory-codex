<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/WalletWorkflow.php';
require_once __DIR__.'/CanonicalJson.php';
require_once __DIR__.'/SpendingLimit.php';
/** Transactional wallet boundary. No provider dispatch; integration needs real MySQL tests. */
final class WalletReservationRepository {
 private static function transaction(\PDO $db, callable $fn,bool $join=false): array {
  if($join){if(!$db->inTransaction()||$db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('ACTIVE_MYSQL_TRANSACTION_REQUIRED');return $fn();}
  if($db->inTransaction()) throw new \DomainException('NESTED_WALLET_TRANSACTION');
  $db->beginTransaction();
  try { $result=$fn(); $db->commit(); return $result; }
  catch(\Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
 }
 private static function groqBound(\PDO $db,int $operation):bool {
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')return false;
  $s=$db->query("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='groq_execution_jobs'");if(!$s->fetchColumn())return false;
  $s=$db->prepare('SELECT operation_id FROM groq_execution_jobs WHERE operation_id=? FOR UPDATE');$s->execute([$operation]);return $s->fetchColumn()!==false;
 }
 private static function one(\PDO $db,string $sql,array $params): ?array {
  $s=$db->prepare($sql);$s->execute($params);$row=$s->fetch(\PDO::FETCH_ASSOC);return $row?:null;
 }
 private static function write(\PDO $db,string $sql,array $params):void {
  $s=$db->prepare($sql);$s->execute($params);if($s->rowCount()!==1)throw new \RuntimeException('WALLET_WRITE_CONFLICT');
 }
 public static function reserve(\PDO $db,int $userId,string $serviceId,string $key,int $quoteCents,array $snapshot):array {return self::reserveInternal($db,$userId,$serviceId,$key,$quoteCents,$snapshot,false);}
 public static function reserveWithinTransaction(\PDO $db,int $userId,string $serviceId,string $key,int $quoteCents,array $snapshot):array {return self::reserveInternal($db,$userId,$serviceId,$key,$quoteCents,$snapshot,true);}
 private static function reserveInternal(\PDO $db,int $userId,string $serviceId,string $key,int $quoteCents,array $snapshot,bool $join):array {
  if($userId<1||!preg_match('/^[a-z][a-z0-9_]{1,99}$/D',$serviceId)||!preg_match('/^[A-Za-z0-9:_-]{16,128}$/D',$key)||$quoteCents<1||$quoteCents>100000000)throw new \InvalidArgumentException('INVALID_RESERVATION_REQUEST');
  if(($snapshot['currency']??null)!=='USD'||($snapshot['service_id']??null)!==$serviceId||($snapshot['client_price_cents']??null)!==$quoteCents||($snapshot['price_status']??null)!=='ESTIMATE_VERIFIED_INPUTS')throw new \DomainException('QUOTE_NOT_VERIFIED');
  $json=json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(strlen($json)>65535)throw new \DomainException('QUOTE_TOO_LARGE');
  return self::transaction($db,static function()use($db,$userId,$serviceId,$key,$quoteCents,$json,$snapshot){
   $wallet=self::one($db,'SELECT id,available_cents,reserved_cents,monthly_limit_cents FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE',[$userId,'USD']);
   if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');
   $wid=(int)$wallet['id'];
   $old=self::one($db,'SELECT id,service_id,quote_cents,quote_snapshot_json,state,reserved_cents FROM billable_operations WHERE wallet_id=? AND idempotency_key=? FOR UPDATE',[$wid,$key]);
   if($old){
    if($old['service_id']!==$serviceId||(int)$old['quote_cents']!==$quoteCents||!CanonicalJson::storedValueMatches((string)$old['quote_snapshot_json'],$snapshot))throw new \DomainException('IDEMPOTENCY_CONFLICT');
    return ['operation_id'=>(int)$old['id'],'state'=>$old['state'],'replayed'=>true];
   }
   if((int)$wallet['available_cents']<$quoteCents)throw new \DomainException('INSUFFICIENT_FUNDS');
   SpendingLimit::check($db,$wallet,$quoteCents);
   self::write($db,'UPDATE wallet_accounts SET available_cents=available_cents-?,reserved_cents=reserved_cents+?,version=version+1 WHERE id=? AND available_cents>=?',[$quoteCents,$quoteCents,$wid,$quoteCents]);
   self::write($db,"INSERT INTO billable_operations(wallet_id,service_id,idempotency_key,quote_snapshot_json,quote_cents,reserved_cents,state) VALUES(?,?,?,?,?,?,'RESERVED')",[$wid,$serviceId,$key,$json,$quoteCents,$quoteCents]);
   $op=(int)$db->lastInsertId();
   self::write($db,'INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents) VALUES(?,?,?,?,?,?)',[$wid,$op,'reserve:'.$op,'RESERVE',-$quoteCents,$quoteCents]);
   return ['operation_id'=>$op,'state'=>'RESERVED','replayed'=>false];
  },$join);
 }
 /** Releases an unused reservation; cannot release running/charged operations. */
 public static function cancel(\PDO $db,int $userId,int $operationId):array {return self::cancelInternal($db,$userId,$operationId,false);}
 public static function cancelWithinTransaction(\PDO $db,int $userId,int $operationId):array {return self::cancelInternal($db,$userId,$operationId,true);}
 private static function cancelInternal(\PDO $db,int $userId,int $operationId,bool $join):array {
  if($userId<1||$operationId<1)throw new \InvalidArgumentException('INVALID_OPERATION');
  return self::transaction($db,static function()use($join,$db,$userId,$operationId){
   $wallet=self::one($db,'SELECT id FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE',[$userId,'USD']);if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');
   $wid=(int)$wallet['id'];$op=self::one($db,'SELECT id,state,reserved_cents FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE',[$operationId,$wid]);if(!$op)throw new \DomainException('OPERATION_NOT_FOUND');if(!$join&&self::groqBound($db,$operationId))throw new \DomainException('GROQ_JOB_REQUIRES_QUEUE_CANCELLATION');
   if($op['state']==='CANCELLED')return ['operation_id'=>$operationId,'state'=>'CANCELLED','replayed'=>true];
   // A linked job that may execute must not silently lose its reservation.
   $linked=self::one($db,'SELECT l.job_id,j.status FROM offline_job_billing_links l INNER JOIN offline_analysis_jobs j ON j.user_id=l.user_id AND j.project_id=l.project_id AND j.job_id=l.job_id WHERE l.operation_id=? FOR UPDATE',[$operationId]);
   if($linked && !in_array($linked['status'],['FAILED','REJECTED'],true))throw new \DomainException('LINKED_JOB_CANCELLATION_UNSAFE');
   if($op['state']!=='RESERVED')throw new \DomainException('CANNOT_CANCEL_OPERATION');
   $amount=(int)$op['reserved_cents'];if($amount<1)throw new \DomainException('INVALID_RESERVED_AMOUNT');
   self::write($db,"UPDATE billable_operations SET state='CANCELLED',reserved_cents=0 WHERE id=? AND state='RESERVED'",[$operationId]);
   self::write($db,'UPDATE wallet_accounts SET available_cents=available_cents+?,reserved_cents=reserved_cents-?,version=version+1 WHERE id=? AND reserved_cents>=?',[$amount,$amount,$wid,$amount]);
   self::write($db,'INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents) VALUES(?,?,?,?,?,?)',[$wid,$operationId,'cancel:'.$operationId,'RELEASE',$amount,-$amount]);
   return ['operation_id'=>$operationId,'state'=>'CANCELLED','replayed'=>false];
  },$join);
 }
 /** Claim a reserved operation before dispatch. Never dispatch on a replay. */
 public static function start(\PDO $db,int $userId,int $operationId):array {return self::startInternal($db,$userId,$operationId,false);}
 public static function startWithinTransaction(\PDO $db,int $userId,int $operationId):array {return self::startInternal($db,$userId,$operationId,true);}
 private static function startInternal(\PDO $db,int $userId,int $operationId,bool $join):array {
  if($userId<1||$operationId<1)throw new \InvalidArgumentException('INVALID_OPERATION');
  return self::transaction($db,static function()use($join,$db,$userId,$operationId){
   $wallet=self::one($db,'SELECT id FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE',[$userId,'USD']);
   if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');
   $op=self::one($db,'SELECT id,state,reserved_cents FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE',[$operationId,(int)$wallet['id']]);
   if(!$op)throw new \DomainException('OPERATION_NOT_FOUND');if(!$join&&self::groqBound($db,$operationId))throw new \DomainException('GROQ_JOB_REQUIRES_QUEUE_CLAIM');
   if($op['state']!=='RESERVED'||(int)$op['reserved_cents']<1)throw new \DomainException('OPERATION_NOT_DISPATCHABLE');
   self::write($db,"UPDATE billable_operations SET state='RUNNING' WHERE id=? AND wallet_id=? AND state='RESERVED'",[$operationId,(int)$wallet['id']]);
   return ['operation_id'=>$operationId,'state'=>'RUNNING','dispatch_claimed'=>true];
  },$join);
 }
 /** Charge no more than the reserved customer quote, releasing unused funds atomically. */
 public static function settle(\PDO $db,int $userId,int $operationId,int $actualChargeCents):array {return self::settleInternal($db,$userId,$operationId,$actualChargeCents,false);}
 public static function settleWithinTransaction(\PDO $db,int $userId,int $operationId,int $actualChargeCents):array {return self::settleInternal($db,$userId,$operationId,$actualChargeCents,true);}
 private static function settleInternal(\PDO $db,int $userId,int $operationId,int $actualChargeCents,bool $join):array {
  if($userId<1||$operationId<1||$actualChargeCents<0)throw new \InvalidArgumentException('INVALID_SETTLEMENT');
  return self::transaction($db,static function()use($join,$db,$userId,$operationId,$actualChargeCents){
   $wallet=self::one($db,'SELECT id,reserved_cents FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE',[$userId,'USD']);
   if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');
   $wid=(int)$wallet['id'];
   $op=self::one($db,'SELECT id,state,quote_cents,reserved_cents,charged_cents FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE',[$operationId,$wid]);
   if(!$op)throw new \DomainException('OPERATION_NOT_FOUND');if(!$join&&self::groqBound($db,$operationId))throw new \DomainException('GROQ_JOB_REQUIRES_ATOMIC_SETTLEMENT');
   if($op['state']==='CHARGED'){
    if((int)$op['charged_cents']!==$actualChargeCents)throw new \DomainException('SETTLEMENT_REPLAY_CONFLICT');
    return ['operation_id'=>$operationId,'state'=>'CHARGED','charged_cents'=>$actualChargeCents,'replayed'=>true];
   }
   // Linked offline jobs have no independently persisted verified billing evidence yet.
   // Refuse the generic settlement path rather than charging for an arbitrary caller-supplied amount.
   $linked=self::one($db,'SELECT user_id,project_id,job_id FROM offline_job_billing_links WHERE operation_id=? FOR UPDATE',[$operationId]);
   if($linked)throw new \DomainException('LINKED_JOB_REQUIRES_VERIFIED_SETTLEMENT');
   if($op['state']!=='RUNNING')throw new \DomainException('OPERATION_NOT_RUNNING');
   $reserved=(int)$op['reserved_cents'];
   $amounts=WalletWorkflow::settle($reserved,$actualChargeCents);
   if((int)$op['quote_cents']<$actualChargeCents)throw new \DomainException('CHARGE_EXCEEDS_QUOTE');
   $released=$amounts['released_cents'];
   self::write($db,"UPDATE billable_operations SET state='CHARGED',reserved_cents=0,charged_cents=? WHERE id=? AND wallet_id=? AND state='RUNNING'",[$actualChargeCents,$operationId,$wid]);
   self::write($db,'UPDATE wallet_accounts SET available_cents=available_cents+?,reserved_cents=reserved_cents-?,version=version+1 WHERE id=? AND reserved_cents>=?',[$released,$reserved,$wid,$reserved]);
   self::write($db,'INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents) VALUES(?,?,?,?,?,?)',[$wid,$operationId,'settle:'.$operationId,'CHARGE_AND_RELEASE',$released,-$reserved]);
   return ['operation_id'=>$operationId,'state'=>'CHARGED','charged_cents'=>$actualChargeCents,'released_cents'=>$released,'replayed'=>false];
  },$join);
 }
 /** Uncertain provider outcome must be reconciled, not silently refunded or retried. */
 public static function flagForReview(\PDO $db,int $userId,int $operationId):array {return self::flagForReviewInternal($db,$userId,$operationId,false);}
 public static function flagForReviewWithinTransaction(\PDO $db,int $userId,int $operationId):array {return self::flagForReviewInternal($db,$userId,$operationId,true);}
 private static function flagForReviewInternal(\PDO $db,int $userId,int $operationId,bool $join):array {
  if($userId<1||$operationId<1)throw new \InvalidArgumentException('INVALID_OPERATION');
  return self::transaction($db,static function()use($join,$db,$userId,$operationId){
   $wallet=self::one($db,'SELECT id FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE',[$userId,'USD']);
   if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');
   $wid=(int)$wallet['id'];
   $op=self::one($db,'SELECT state FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE',[$operationId,$wid]);
   if(!$op)throw new \DomainException('OPERATION_NOT_FOUND');if(!$join&&self::groqBound($db,$operationId))throw new \DomainException('GROQ_JOB_REQUIRES_STATE_REVIEW');
   if($op['state']==='REVIEW_REQUIRED')return ['operation_id'=>$operationId,'state'=>'REVIEW_REQUIRED','replayed'=>true];
   if($op['state']!=='RUNNING')throw new \DomainException('REVIEW_NOT_ALLOWED');
   self::write($db,"UPDATE billable_operations SET state='REVIEW_REQUIRED' WHERE id=? AND wallet_id=? AND state='RUNNING'",[$operationId,$wid]);
   return ['operation_id'=>$operationId,'state'=>'REVIEW_REQUIRED','replayed'=>false];
  },$join);
 }

 /** Manual, evidence-backed resolution of uncertain provider execution. No automatic retry. */
 public static function reconcile(\PDO $db,int $userId,int $operationId,int $chargeCents,string $reviewer,string $evidence):array {return self::reconcileInternal($db,$userId,$operationId,$chargeCents,$reviewer,$evidence,false);}
 public static function reconcileWithinTransaction(\PDO $db,int $userId,int $operationId,int $chargeCents,string $reviewer,string $evidence):array {return self::reconcileInternal($db,$userId,$operationId,$chargeCents,$reviewer,$evidence,true);}
 private static function reconcileInternal(\PDO $db,int $userId,int $operationId,int $chargeCents,string $reviewer,string $evidence,bool $join):array {
  if($userId<1||$operationId<1||$chargeCents<0||!preg_match('/^[A-Za-z0-9._@-]{3,100}$/D',$reviewer)||strlen(trim($evidence))<12||strlen($evidence)>4000)throw new \InvalidArgumentException('INVALID_RECONCILIATION');
  return self::transaction($db,static function()use($join,$db,$userId,$operationId,$chargeCents,$reviewer,$evidence){
   $wallet=self::one($db,'SELECT id FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE',[$userId,'USD']);
   if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');
   $wid=(int)$wallet['id'];
   $op=self::one($db,'SELECT state,reserved_cents,quote_cents,charged_cents FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE',[$operationId,$wid]);
   if(!$op)throw new \DomainException('OPERATION_NOT_FOUND');if(!$join&&self::groqBound($db,$operationId))throw new \DomainException('GROQ_JOB_REQUIRES_ATOMIC_RECONCILIATION');
   if($op['state']==='CHARGED'&&(int)$op['charged_cents']===$chargeCents)return ['operation_id'=>$operationId,'state'=>'CHARGED','replayed'=>true];
   // Manual reconciliation must not bypass verified settlement for a linked offline job.
   $linked=self::one($db,'SELECT operation_id FROM offline_job_billing_links WHERE operation_id=? FOR UPDATE',[$operationId]);
   if($linked)throw new \DomainException('LINKED_JOB_REQUIRES_VERIFIED_SETTLEMENT');
   if($op['state']!=='REVIEW_REQUIRED')throw new \DomainException('RECONCILIATION_STATE_CONFLICT');
   $reserved=(int)$op['reserved_cents'];
   if($chargeCents>$reserved||$chargeCents>(int)$op['quote_cents'])throw new \DomainException('CHARGE_EXCEEDS_RESERVATION');
   $release=$reserved-$chargeCents;
   self::write($db,"UPDATE billable_operations SET state='CHARGED',reserved_cents=0,charged_cents=? WHERE id=? AND wallet_id=? AND state='REVIEW_REQUIRED'",[$chargeCents,$operationId,$wid]);
   self::write($db,'UPDATE wallet_accounts SET available_cents=available_cents+?,reserved_cents=reserved_cents-?,version=version+1 WHERE id=? AND reserved_cents>=?',[$release,$reserved,$wid,$reserved]);
   self::write($db,'INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents) VALUES(?,?,?,?,?,?)',[$wid,$operationId,'reconcile:'.$operationId,'CHARGE_AND_RELEASE',$release,-$reserved]);
   self::write($db,'INSERT INTO wallet_reconciliation_audit(wallet_id,operation_id,reviewer,evidence,charged_cents) VALUES(?,?,?,?,?)',[$wid,$operationId,$reviewer,$evidence,$chargeCents]);
   return ['operation_id'=>$operationId,'state'=>'CHARGED','charged_cents'=>$chargeCents,'released_cents'=>$release,'replayed'=>false];
  },$join);
 }

}
