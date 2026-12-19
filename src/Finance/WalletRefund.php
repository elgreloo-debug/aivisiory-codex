<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/JobBillingPolicy.php';
/** Trusted internal credit. Never calls a payment provider. */
final class WalletRefund {
 public static function credit(\PDO $db,int $user,int $operation,int $cents,string $key):array {
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql'||$db->inTransaction())throw new \DomainException('INVALID_REFUND_TRANSACTION');
  $db->beginTransaction();try{$result=self::creditInTransaction($db,$user,$operation,$cents,$key);$db->commit();return $result;}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 /** Caller owns an authenticated transaction; wallet and audit commit together. */
 public static function creditInTransaction(\PDO $db,int $user,int $operation,int $cents,string $key):array {
  if(!$db->inTransaction()||$db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql')throw new \DomainException('REFUND_TRANSACTION_REQUIRED');
  if($user<1||$operation<1||$cents<1||!preg_match('/^[a-zA-Z0-9_-]{16,64}$/D',$key))throw new \InvalidArgumentException('INVALID_REFUND');
  $event='refund:'.$operation.':'.$key;
   $s=$db->prepare('SELECT id FROM wallet_accounts WHERE user_id=? AND currency=? FOR UPDATE');$s->execute([$user,'USD']);$wid=$s->fetchColumn();if($wid===false)throw new \DomainException('WALLET_NOT_FOUND');
   $s=$db->prepare('SELECT state,charged_cents FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE');$s->execute([$operation,$wid]);$op=$s->fetch(\PDO::FETCH_ASSOC);if(!$op||$op['state']!=='CHARGED')throw new \DomainException('OPERATION_NOT_REFUNDABLE');
   // An operator may already have a REPEATABLE READ snapshot from before the wallet lock.
   // Both replay and cap checks must read the latest ledger under that lock.
   $s=$db->prepare('SELECT available_delta_cents FROM wallet_ledger WHERE wallet_id=? AND event_key=? FOR UPDATE');$s->execute([$wid,$event]);$old=$s->fetchColumn();
   if($old!==false){if((int)$old!==$cents)throw new \DomainException('REFUND_REPLAY_CONFLICT');return ['refunded_cents'=>$cents,'replayed'=>true];}
   $s=$db->prepare("SELECT COALESCE(SUM(available_delta_cents),0) FROM wallet_ledger WHERE wallet_id=? AND operation_id=? AND event_type='REFUND' FOR UPDATE");$s->execute([$wid,$operation]);$refunded=JobBillingPolicy::parseDatabaseNonnegativeCents($s->fetchColumn());
   $charged=JobBillingPolicy::parseDatabaseCents($op['charged_cents']);if($cents>$charged-$refunded)throw new \DomainException('REFUND_EXCEEDS_CHARGE');
   $s=$db->prepare('UPDATE wallet_accounts SET available_cents=available_cents+?,version=version+1 WHERE id=?');$s->execute([$cents,$wid]);
   $s=$db->prepare('INSERT INTO wallet_ledger(wallet_id,operation_id,event_key,event_type,available_delta_cents,reserved_delta_cents) VALUES(?,?,?,?,?,0)');$s->execute([$wid,$operation,$event,'REFUND',$cents]);
   return ['refunded_cents'=>$cents,'replayed'=>false];
 }
}
