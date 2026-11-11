<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/../Finance/CanonicalJson.php';
use AIVisiory\Finance\CanonicalJson;
/** Server HMAC binds the complete immutable quote/request snapshot, identity and expiry. */
final class GroqQuoteConsent {
 private static function b64(string $s):string{return rtrim(strtr(base64_encode($s),'+/','-_'),'=');}
 public static function issue(array $job,array $snapshot,int $expiry,string $secret):string {
  if(strlen($secret)<32||$expiry<1)throw new \InvalidArgumentException('INVALID_CONSENT_CONFIG');
  $p=['job_id'=>$job['id'],'tenant_id'=>(int)$job['tenant_id'],'project_id'=>(int)$job['project_id'],'user_id'=>(int)$job['user_id'],'snapshot_sha256'=>CanonicalJson::digest($snapshot),'expires_at'=>$expiry];
  $encoded=self::b64(json_encode($p,JSON_THROW_ON_ERROR));return $encoded.'.'.self::b64(hash_hmac('sha256',$encoded,$secret,true));
 }
 public static function verify(string $token,array $job,array $snapshot,int $now,string $secret):void {
  if(strlen($secret)<32||strlen($token)>2048||!preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D',$token))throw new \DomainException('GROQ_CONSENT_INVALID');
  [$encoded,$signature]=explode('.',$token,2);if(!hash_equals(self::b64(hash_hmac('sha256',$encoded,$secret,true)),$signature))throw new \DomainException('GROQ_CONSENT_INVALID');
  try{$p=json_decode(base64_decode(strtr($encoded,'-_','+/'),true),true,16,JSON_THROW_ON_ERROR);}catch(\Throwable $e){throw new \DomainException('GROQ_CONSENT_INVALID');}
  if(!is_array($p)||!is_int($p['expires_at']??null)||$p['expires_at']<=$now||!hash_equals(self::issue($job,$snapshot,$p['expires_at'],$secret),$token))throw new \DomainException('GROQ_CONSENT_MISMATCH_OR_EXPIRED');
 }
}
