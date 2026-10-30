<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
/** Fail-closed policy for associating an offline job with a wallet operation.
 * This pure boundary never authorizes a charge from an unverified result.
 */
final class JobBillingPolicy {
 public static function bindingKey(int $userId,int $projectId,string $jobId):string {
  if($userId<1||$projectId<1||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$jobId))throw new \InvalidArgumentException('INVALID_JOB_SCOPE');
  return 'offline-job:'.hash('sha256',$userId.':'.$projectId.':'.$jobId);
 }
 /** Convert a PDO DECIMAL/INTEGER amount without PHP's lossy numeric coercion. */
 public static function parseDatabaseCents(mixed $value):int {
  if(is_int($value)) {
   if($value<1)throw new \DomainException('INVALID_DATABASE_CENTS');
   return $value;
  }
  if(!is_string($value)||!preg_match('/^[1-9][0-9]*$/D',$value))
   throw new \DomainException('INVALID_DATABASE_CENTS');
  $max=(string)PHP_INT_MAX;
  if(strlen($value)>strlen($max)||(strlen($value)===strlen($max)&&strcmp($value,$max)>0))
   throw new \DomainException('INVALID_DATABASE_CENTS');
  return (int)$value;
 }
 /** Wallet balances may be zero; reject fractional, signed, exponent or overflowing DB values. */
 public static function parseDatabaseNonnegativeCents(mixed $value):int {
  if($value===0||$value==='0')return 0;
  return self::parseDatabaseCents($value);
 }
 public static function assertBinding(array $job,array $operation,array $quote):void {
  foreach(['user_id','project_id','job_id','service_id','status'] as $field)if(!array_key_exists($field,$job))throw new \DomainException('JOB_BINDING_INCOMPLETE');
  if(!is_int($job['user_id'])||$job['user_id']<1||!is_int($job['project_id'])||$job['project_id']<1
     ||!is_string($job['job_id'])||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$job['job_id']))
    throw new \DomainException('INVALID_JOB_SCOPE');
  if(!in_array($job['status'],['CREATED','VALIDATED'],true))throw new \DomainException('JOB_ALREADY_DISPATCHED');
  if(($operation['state']??null)!=='RESERVED')throw new \DomainException('OPERATION_NOT_RESERVED');
  if(($operation['service_id']??null)!==$job['service_id'])throw new \DomainException('SERVICE_MISMATCH');
  if(($operation['idempotency_key']??null)!==self::bindingKey((int)$job['user_id'],(int)$job['project_id'],(string)$job['job_id']))throw new \DomainException('BINDING_KEY_MISMATCH');
  if(($quote['currency']??null)!=='USD'||($quote['price_status']??null)!=='ESTIMATE_VERIFIED_INPUTS'||($quote['service_id']??null)!==$job['service_id'])throw new \DomainException('QUOTE_NOT_VERIFIED');
  if(!isset($operation['quote_cents'])||!is_int($operation['quote_cents'])||$operation['quote_cents']<1||($quote['client_price_cents']??null)!==$operation['quote_cents'])throw new \DomainException('QUOTE_AMOUNT_MISMATCH');
 }
 public static function settlementDecision(array $job,array $operation,int $verifiedChargeCents):string {
  if($verifiedChargeCents<0)throw new \InvalidArgumentException('INVALID_CHARGE');
  $state=$operation['state']??null;
  $status=$job['status']??null;
  // An already charged operation must never be charged again, even if the job
  // record subsequently becomes inconsistent. Such conflicts require review.
  if($state==='CHARGED') {
   if($status!=='SUCCEEDED'||!array_key_exists('charged_cents',$operation)
      ||!is_int($operation['charged_cents'])
      ||$operation['charged_cents']<1
      ||$verifiedChargeCents<1
      ||$operation['charged_cents']!==$verifiedChargeCents)
    return 'MANUAL_RECONCILIATION';
   return 'RECONCILE_EXISTING_CHARGE';
  }
  if($state==='REVIEW_REQUIRED')return 'MANUAL_RECONCILIATION';
  if($status==='SUCCEEDED'&&$state==='RUNNING') {
   if(($job['result_verified']??false)!==true)return 'MANUAL_RECONCILIATION';
   $reserved=$operation['reserved_cents']??null;
   if(!is_int($reserved)||$reserved<1||$verifiedChargeCents<1||$verifiedChargeCents>$reserved)
    return 'MANUAL_RECONCILIATION';
   return 'ELIGIBLE_FOR_TRANSACTIONAL_SETTLEMENT';
  }
  if(in_array($status,['FAILED','REJECTED'],true)&&$state==='RESERVED') {
   $reserved=$operation['reserved_cents']??null;
   if(!is_int($reserved)||$reserved<1)return 'MANUAL_RECONCILIATION';
   return 'ELIGIBLE_FOR_RESERVATION_RELEASE';
  }
  return 'MANUAL_RECONCILIATION';
 }
}
