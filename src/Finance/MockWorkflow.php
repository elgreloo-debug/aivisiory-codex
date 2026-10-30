<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
require_once __DIR__.'/../Services/OfflineJobCancellation.php';require_once __DIR__.'/../Services/JobSupervisor.php';require_once __DIR__.'/WalletReservationRepository.php';
/** Explicit isolated local test mode. Cannot activate on a production/staging database. */
final class MockWorkflow {
 public static function enabled(\PDO $db):bool {
  return getenv('AIVISIORY_ENV')==='test'&&getenv('AIVISIORY_ENABLE_MOCK_WORKFLOW')==='YES'&&$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'&&$db->query('SELECT DATABASE()')->fetchColumn()==='aivisiory_integration_test';
 }
 public static function guard(\PDO $db):void{if(!self::enabled($db))throw new \RuntimeException('FORBIDDEN');}
 public static function quote(string $service):array{return ['service_id'=>$service,'currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>125,'mock'=>true];}
 public static function secret():string{$seed=(string)getenv('AIVISIORY_RATE_SECRET');if(strlen($seed)<32)throw new \RuntimeException('MOCK_SECRET_UNAVAILABLE');return hash_hmac('sha256','mock-quotes-v517',$seed);}
 public static function ttl():int{$n=(int)(getenv('AIVISIORY_MOCK_QUOTE_TTL')?:60);return max(1,min(600,$n));}
 public static function fund(\PDO $db,int $user):array {
  self::guard($db);$db->beginTransaction();try{
   $db->prepare("INSERT INTO wallet_accounts(user_id,currency) VALUES(?,'USD') ON DUPLICATE KEY UPDATE id=id")->execute([$user]);$q=$db->prepare("SELECT id FROM wallet_accounts WHERE user_id=? AND currency='USD' FOR UPDATE");$q->execute([$user]);$wallet=(int)$q->fetchColumn();
   $key='mock-credit-v517';$q=$db->prepare('SELECT id FROM wallet_topups WHERE wallet_id=? AND idempotency_key=?');$q->execute([$wallet,$key]);if($q->fetchColumn()){$db->commit();return ['credited_cents'=>5000,'replayed'=>true];}
   $ref='DEMO-CAPTURE-v517-'.$user;$db->prepare("INSERT INTO wallet_topups(wallet_id,idempotency_key,amount_cents,currency,state,provider_order_id,provider_capture_id) VALUES(?,?,5000,'USD','COMPLETED',?,?)")->execute([$wallet,$key,'DEMO-ORDER-v517-'.$user,$ref]);$id=(int)$db->lastInsertId();
   $db->prepare('UPDATE wallet_accounts SET available_cents=available_cents+5000,version=version+1 WHERE id=?')->execute([$wallet]);$db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents,external_reference) VALUES(?,?,'TOPUP',5000,0,?)")->execute([$wallet,'topup:'.$id,$ref]);$db->commit();return ['credited_cents'=>5000,'replayed'=>false];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function execute(\PDO $db,int $user,int $project,string $job,bool $review=false):array {
  self::guard($db);$q=$db->prepare('SELECT o.quote_snapshot_json,o.state,o.id FROM offline_job_billing_links l JOIN billable_operations o ON o.id=l.operation_id JOIN wallet_accounts w ON w.id=o.wallet_id AND w.user_id=l.user_id WHERE l.user_id=? AND l.project_id=? AND l.job_id=?');$q->execute([$user,$project,$job]);$row=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$row||(json_decode($row['quote_snapshot_json'],true)['mock']??false)!==true)throw new \DomainException('MOCK_RESERVATION_REQUIRED');
  if($review){\AIVisiory\Finance\OfflineJobStart::claim($db,$user,$project,$job);WalletReservationRepository::flagForReview($db,$user,(int)$row['id']);$record=\AIVisiory\Services\MySqlOfflineJobRepository::advance($db,$user,$project,$job,2,'FAILED','MOCK_REVIEW_SCENARIO');return ['status'=>$record['status'],'billing_status'=>'REVIEW_REQUIRED','mock'=>true];}
  return \AIVisiory\Services\JobSupervisor::run($db,$user,$project,$job,15)+['mock'=>true];
 }
}
