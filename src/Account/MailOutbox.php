<?php
declare(strict_types=1);
namespace AIVisiory\Account;
require_once __DIR__.'/AccountText.php';
/** Encrypted durable mail queue. Local export and PHP handoff are separate operations. */
final class MailOutbox {
 private static function key():string {
  $key=(string)(getenv('AIVISIORY_MAIL_ENCRYPTION_KEY')?:'');
  if(!preg_match('/^[a-f0-9]{64}$/iD',$key))throw new \RuntimeException('MAIL_KEY_REQUIRED');
  return hex2bin($key);
 }
 public static function baseUrl():string {
  $url=rtrim((string)(getenv('AIVISIORY_PUBLIC_URL')?:''),'/');$parts=parse_url($url);
  if(!is_array($parts)||!filter_var($url,FILTER_VALIDATE_URL)||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||preg_match('/[\x00-\x20\x7f]/',$url))throw new \RuntimeException('MAIL_BASE_URL_REQUIRED');
  $local=in_array(getenv('AIVISIORY_ENV'),['development','test'],true);
  if(($parts['scheme']??'')!=='https'&&!($local&&($parts['scheme']??'')==='http'&&in_array($parts['host']??'',['127.0.0.1','localhost','[::1]'],true)))throw new \RuntimeException('MAIL_HTTPS_REQUIRED');
  if(($parts['path']??'')!=='/aivisiory')throw new \RuntimeException('MAIL_BASE_PATH_REQUIRED');
  return $url;
 }
 public static function assertConfigured():void {self::key();self::baseUrl();}
 public static function queue(\PDO $db,int $user,string $email,string $purpose,string $token,string $locale):void {
  if(!$db->inTransaction())throw new \LogicException('TRANSACTION_REQUIRED');
  if($user<1||!in_array($purpose,['verify','reset'],true)||!preg_match('/^[a-f0-9]{64}$/D',$token)||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('INVALID_MAIL_INPUT');
  $locale=AccountText::locale($locale);$t=AccountText::get($locale);
  $url=self::baseUrl().($purpose==='verify'?'/verify-email':'/reset-password').'?'.http_build_query(['token'=>$token,'lang'=>$locale]);
  $payload=['to'=>$email,'subject'=>$t['mail_'.$purpose.'_subject'],'text'=>$t['mail_'.$purpose.'_text']."\n\n".$url];
  $nonce=random_bytes(12);$tag='';$cipher=openssl_encrypt(json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$nonce,$tag,'aivisiory-mail-v1');
  if($cipher===false)throw new \RuntimeException('MAIL_ENCRYPTION_FAILED');
  $db->prepare('INSERT INTO account_mail_outbox(user_id,payload_ciphertext,created_at) VALUES(?,?,UTC_TIMESTAMP())')->execute([$user,$nonce.$tag.$cipher]);
 }
 public static function decode(string $payload):array {
  if(strlen($payload)<29)throw new \RuntimeException('INVALID_MAIL_PAYLOAD');
  $plain=openssl_decrypt(substr($payload,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($payload,0,12),substr($payload,12,16),'aivisiory-mail-v1');
  if(!is_string($plain))throw new \RuntimeException('INVALID_MAIL_PAYLOAD');
  return json_decode($plain,true,32,JSON_THROW_ON_ERROR);
 }
 public static function exportLocal(\PDO $db,string $directory,int $limit=20):int {
  if(!in_array(getenv('AIVISIORY_ENV'),['development','test'],true)||getenv('AIVISIORY_ALLOW_LOCAL_MAIL')!=='YES')throw new \RuntimeException('LOCAL_MAIL_DISABLED');
  self::assertConfigured();$real=realpath($directory);$root=realpath(dirname(__DIR__,2));
  if(!$real||!is_dir($real)||is_link($directory)||$real===$root||str_starts_with($real,$root.DIRECTORY_SEPARATOR))throw new \RuntimeException('PRIVATE_MAIL_DIRECTORY_REQUIRED');
  if(!chmod($real,0700))throw new \RuntimeException('PRIVATE_MAIL_DIRECTORY_REQUIRED');
  $count=0;
  for($i=0;$i<max(1,min($limit,100));$i++){
   $db->beginTransaction();$tmp=null;
   try {
    $row=$db->query('SELECT id,payload_ciphertext FROM account_mail_outbox WHERE local_exported_at IS NULL AND mail_state=0 ORDER BY id LIMIT 1 FOR UPDATE')->fetch(\PDO::FETCH_ASSOC);
    if(!$row){$db->commit();break;}
    $data=json_encode(self::decode($row['payload_ciphertext']),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
    $target=$real.DIRECTORY_SEPARATOR.'mail-'.(int)$row['id'].'.json';
    $tmp=tempnam($real,'.mail-');if($tmp===false||file_put_contents($tmp,$data)!==strlen($data)||!chmod($tmp,0600)||!rename($tmp,$target))throw new \RuntimeException('LOCAL_MAIL_WRITE_FAILED');$tmp=null;
    $db->prepare('UPDATE account_mail_outbox SET local_exported_at=UTC_TIMESTAMP() WHERE id=?')->execute([$row['id']]);$db->commit();$count++;
   }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();if($tmp!==null&&is_file($tmp))unlink($tmp);throw $e;}
  }
  return $count;
 }
}
