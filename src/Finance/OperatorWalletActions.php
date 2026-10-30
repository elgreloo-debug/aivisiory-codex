<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/WalletRefund.php';require_once __DIR__.'/OfflineJobRecovery.php';
final class OperatorWalletActions {
 private static function admin(\PDO $db,int $id):void {
  $q=$db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row||!(bool)$row['enabled']||!in_array($row['role'],['owner','operator'],true))throw new \RuntimeException('FORBIDDEN');
 }
 private static function validate(int $admin,int $operation,string $key,string $reason):string {
  $reason=trim($reason);if(min($admin,$operation)<1||!preg_match('/^[a-f0-9]{32,64}$/D',$key)||mb_strlen($reason)<10||strlen($reason)>2000||!preg_match('//u',$reason)||str_contains($reason,"\0"))throw new \InvalidArgumentException('INVALID_OPERATOR_ACTION');return $reason;
 }
 private static function replay(\PDO $db,int $admin,int $operation,string $key,string $reason,string $action,int $amount):?array {
  $q=$db->prepare('SELECT operation_id,action,amount_cents,reason,result_json FROM operator_wallet_actions WHERE admin_id=? AND request_key=?');$q->execute([$admin,$key]);$old=$q->fetch(\PDO::FETCH_ASSOC);if(!$old)return null;
  if((int)$old['operation_id']!==$operation||$old['action']!==$action||(int)$old['amount_cents']!==$amount||$old['reason']!==$reason)throw new \DomainException('OPERATOR_REPLAY_CONFLICT');$r=json_decode($old['result_json'],true,32,JSON_THROW_ON_ERROR);$r['replayed']=true;return $r;
 }
 private static function audit(\PDO $db,int $admin,int $operation,string $key,string $reason,string $action,int $amount,array $result):void {
  $q=$db->prepare('INSERT INTO operator_wallet_actions(admin_id,operation_id,request_key,action,amount_cents,reason,result_json) VALUES(?,?,?,?,?,?,?)');$q->execute([$admin,$operation,$key,$action,$amount,$reason,json_encode($result,JSON_THROW_ON_ERROR)]);
 }
 public static function refund(\PDO $db,int $admin,int $operation,int $cents,string $key,string $reason):array {
  $reason=self::validate($admin,$operation,$key,$reason);if($cents<1||$cents>100000000||$db->inTransaction())throw new \InvalidArgumentException('INVALID_REFUND');$db->beginTransaction();
  try{self::admin($db,$admin);$old=self::replay($db,$admin,$operation,$key,$reason,'REFUND',$cents);if($old!==null){$db->commit();return $old;}
   $q=$db->prepare('SELECT w.user_id FROM billable_operations o JOIN wallet_accounts w ON w.id=o.wallet_id WHERE o.id=?');$q->execute([$operation]);$user=$q->fetchColumn();if($user===false)throw new \DomainException('OPERATION_NOT_FOUND');
   $result=WalletRefund::creditInTransaction($db,(int)$user,$operation,$cents,$key);self::audit($db,$admin,$operation,$key,$reason,'REFUND',$cents,$result);$db->commit();return $result;
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 /** Only persisted terminal evidence can resolve a review; uncertain RUNNING stays held. */
 public static function reconcile(\PDO $db,int $admin,int $operation,string $key,string $reason):array {
  $reason=self::validate($admin,$operation,$key,$reason);if($db->inTransaction())throw new \LogicException('TRANSACTION_CONFLICT');$db->beginTransaction();
  try{self::admin($db,$admin);$old=self::replay($db,$admin,$operation,$key,$reason,'RECONCILE_REQUEST',0);
   $q=$db->prepare('SELECT w.id,w.user_id,l.project_id,l.job_id FROM billable_operations o JOIN wallet_accounts w ON w.id=o.wallet_id JOIN offline_job_billing_links l ON l.operation_id=o.id AND l.user_id=w.user_id WHERE o.id=?');$q->execute([$operation]);$scope=$q->fetch(\PDO::FETCH_ASSOC);if(!$scope)throw new \DomainException('LINKED_JOB_NOT_FOUND');
   $q=$db->prepare('SELECT id FROM wallet_accounts WHERE id=? FOR UPDATE');$q->execute([$scope['id']]);$q=$db->prepare('SELECT state FROM billable_operations WHERE id=? FOR UPDATE');$q->execute([$operation]);$state=$q->fetchColumn();
   $q=$db->prepare('SELECT status FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id=? FOR UPDATE');$q->execute([$scope['user_id'],$scope['project_id'],$scope['job_id']]);$status=$q->fetchColumn();
   if(!in_array($status,['SUCCEEDED','FAILED','REJECTED'],true))throw new \DomainException('UNRESOLVED_EXECUTION');
   if($state==='REVIEW_REQUIRED')$db->prepare("UPDATE billable_operations SET state='RUNNING' WHERE id=? AND state='REVIEW_REQUIRED'")->execute([$operation]);
   if($old===null)self::audit($db,$admin,$operation,$key,$reason,'RECONCILE_REQUEST',0,['job_status'=>$status,'replayed'=>false]);$db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
  // Recoverable boundary: a crash here leaves a terminal job eligible for normal recovery.
  $result=OfflineJobRecovery::reconcile($db,(int)$scope['user_id'],(int)$scope['project_id'],$scope['job_id']);
  $db->beginTransaction();try{self::admin($db,$admin);$resultKey=hash('sha256',$key.':result');if(self::replay($db,$admin,$operation,$resultKey,$reason,'RECONCILE_RESULT',0)===null)self::audit($db,$admin,$operation,$resultKey,$reason,'RECONCILE_RESULT',0,$result);$db->commit();}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}return $result;
 }
}
