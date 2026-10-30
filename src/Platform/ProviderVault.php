<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
/** Encrypted storage only: never executes provider calls, never logs secrets. */
final class ProviderVault {
 public const PROVIDERS=['groq','anthropic','dataforseo','google','paypal'];
 public static function validProvider(string $provider):bool {return in_array($provider,self::PROVIDERS,true);}
 public static function encrypt(string $provider,string $secret):string {
  if(!self::validProvider($provider)||strlen($secret)<8||strlen($secret)>8192||str_contains($secret,"\0"))throw new \InvalidArgumentException('INVALID_PROVIDER_SECRET');
  $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($secret,'aes-256-gcm',PlatformAuth::key(),OPENSSL_RAW_DATA,$iv,$tag,'platform-provider-v1:'.$provider);
  if($cipher===false)throw new \RuntimeException('ENCRYPTION_FAILED');return base64_encode($iv.$tag.$cipher);
 }
 public static function decrypt(string $provider,string $payload):string {
  if(!self::validProvider($provider))throw new \InvalidArgumentException('INVALID_PROVIDER');
  $data=base64_decode($payload,true);if($data===false||strlen($data)<36)throw new \RuntimeException('INVALID_CIPHERTEXT');
  $value=openssl_decrypt(substr($data,28),'aes-256-gcm',PlatformAuth::key(),OPENSSL_RAW_DATA,substr($data,0,12),substr($data,12,16),'platform-provider-v1:'.$provider);
  if(!is_string($value))throw new \RuntimeException('DECRYPT_FAILED');return $value;
 }
 public static function fingerprint(string $secret):string {return substr(hash_hmac('sha256',$secret,PlatformAuth::key()),0,16);}
 public static function save(\PDO $db,string $provider,string $secret,int $actorId):void {
  if($actorId<1)throw new \InvalidArgumentException('INVALID_ACTOR');
  $cipher=self::encrypt($provider,$secret);$fingerprint=self::fingerprint($secret);
  $db->beginTransaction();try{
   $q=$db->prepare('INSERT INTO platform_provider_credentials (provider,secret_ciphertext,key_fingerprint,updated_by) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE secret_ciphertext=VALUES(secret_ciphertext),key_fingerprint=VALUES(key_fingerprint),updated_by=VALUES(updated_by)');
   $q->execute([$provider,$cipher,$fingerprint,$actorId]);
   $a=$db->prepare('INSERT INTO platform_provider_audit (provider,admin_id,action) VALUES (?,?,?)');$a->execute([$provider,$actorId,'SET']);$db->commit();
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function remove(\PDO $db,string $provider,int $actorId):void {
  if(!self::validProvider($provider)||$actorId<1)throw new \InvalidArgumentException('INVALID_REQUEST');
  $db->beginTransaction();try{$q=$db->prepare('DELETE FROM platform_provider_credentials WHERE provider=?');$q->execute([$provider]);$a=$db->prepare('INSERT INTO platform_provider_audit (provider,admin_id,action) VALUES (?,?,?)');$a->execute([$provider,$actorId,'REMOVE']);$db->commit();}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
 public static function statuses(\PDO $db):array {
  $rows=$db->query('SELECT provider,key_fingerprint,updated_at FROM platform_provider_credentials')->fetchAll(\PDO::FETCH_ASSOC);
  $result=[];foreach($rows as $row){if(self::validProvider((string)$row['provider']))$result[$row['provider']]=['fingerprint'=>$row['key_fingerprint'],'updated_at'=>$row['updated_at']];}return $result;
 }
}
