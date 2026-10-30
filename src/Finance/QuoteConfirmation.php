<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
/** Server-signed, expiring customer consent to a specific fixed USD quote and job. */
final class QuoteConfirmation {
 public static function issue(int $userId,int $projectId,string $jobId,array $quote,int $expiresAt,string $secret):string {
  self::assertQuote($userId,$projectId,$jobId,$quote);
  if($expiresAt<1||strlen($secret)<32)throw new \InvalidArgumentException('INVALID_CONFIRMATION_CONFIG');
  $payload=['user_id'=>$userId,'project_id'=>$projectId,'job_id'=>$jobId,'service_id'=>$quote['service_id'],'price_cents'=>$quote['client_price_cents'],'currency'=>'USD','expires_at'=>$expiresAt];
  $encoded=self::b64(json_encode($payload,JSON_THROW_ON_ERROR));
  return $encoded.'.'.self::b64(hash_hmac('sha256',$encoded,$secret,true));
 }
 public static function verify(string $token,int $userId,int $projectId,string $jobId,array $quote,int $now,string $secret):void {
  self::assertQuote($userId,$projectId,$jobId,$quote);
  if(strlen($secret)<32||strlen($token)>2048||!preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D',$token))throw new \DomainException('CONFIRMATION_INVALID');
  [$encoded,$signature]=explode('.',$token,2);
  if(!hash_equals(self::b64(hash_hmac('sha256',$encoded,$secret,true)),$signature))throw new \DomainException('CONFIRMATION_INVALID');
  $raw=base64_decode(strtr($encoded,'-_','+/'),true);
  if($raw===false)throw new \DomainException('CONFIRMATION_INVALID');
  try{$p=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\JsonException $e){throw new \DomainException('CONFIRMATION_INVALID');}
  if(!is_array($p)||($p['user_id']??null)!==$userId||($p['project_id']??null)!==$projectId||($p['job_id']??null)!==$jobId||($p['service_id']??null)!==$quote['service_id']||($p['price_cents']??null)!==$quote['client_price_cents']||($p['currency']??null)!=='USD'||!is_int($p['expires_at']??null)||$p['expires_at']<=$now)throw new \DomainException('CONFIRMATION_MISMATCH_OR_EXPIRED');
 }
 private static function assertQuote(int $userId,int $projectId,string $jobId,array $quote):void {
  if($userId<1||$projectId<1||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$jobId)||!is_string($quote['service_id']??null)||!preg_match('/^[a-z][a-z0-9_]*$/D',$quote['service_id'])||($quote['currency']??null)!=='USD'||($quote['price_status']??null)!=='ESTIMATE_VERIFIED_INPUTS'||($quote['billing_model']??null)!=='FIXED_PRICE'||!is_int($quote['client_price_cents']??null)||$quote['client_price_cents']<1)throw new \DomainException('UNVERIFIED_FIXED_QUOTE');
 }
 private static function b64(string $raw):string{return rtrim(strtr(base64_encode($raw),'+/','-_'),'=');}
}
