<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
final class PlatformAuth {
 public static function tabScript(?string $revision=null):string {
  $_SESSION['platform_tab']??=bin2hex(random_bytes(16));
  $version=hash_file('sha256',__DIR__.'/../../public/assets/js/platform-tabs.js');
  $scope=$revision===null?'':' data-scope="'.htmlspecialchars($revision,ENT_QUOTES,'UTF-8').'"';
  return '<script'.$scope.' defer src="/aivisiory/assets/js/platform-tabs.js?v='.$version.'" data-tab="'.htmlspecialchars($_SESSION['platform_tab'],ENT_QUOTES,'UTF-8').'"></script>';
 }
 public static function key():string {
  $raw=getenv('AIVISIORY_PLATFORM_ENCRYPTION_KEY')?:'';
  if(!preg_match('/^[a-f0-9]{64}$/iD',$raw))throw new \RuntimeException('PLATFORM_KEY_REQUIRED');
  return hex2bin($raw);
 }
 public static function encryptSecret(string $secret):string {
  if(!preg_match('/^[A-Z2-7]{32}$/D',$secret))throw new \InvalidArgumentException('INVALID_TOTP_SECRET');
  $nonce=random_bytes(12);$tag='';$encrypted=openssl_encrypt($secret,'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$nonce,$tag,'platform-totp-v1');
  if($encrypted===false)throw new \RuntimeException('ENCRYPTION_FAILED');return base64_encode($nonce.$tag.$encrypted);
 }
 public static function decryptSecret(string $payload):string {
  $data=base64_decode($payload,true);if($data===false||strlen($data)<29)throw new \RuntimeException('INVALID_SECRET');
  $secret=openssl_decrypt(substr($data,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($data,0,12),substr($data,12,16),'platform-totp-v1');
  if(!is_string($secret)||!preg_match('/^[A-Z2-7]{32}$/D',$secret))throw new \RuntimeException('INVALID_SECRET');return $secret;
 }
 public static function totp(string $secret,int $step):string {
  if($step<0||!preg_match('/^[A-Z2-7]{32}$/D',$secret))throw new \InvalidArgumentException('INVALID_TOTP');
  $bits='';foreach(str_split($secret) as $char){$index=strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567',$char);$bits.=str_pad(decbin($index),5,'0',STR_PAD_LEFT);}
  $key='';foreach(str_split(substr($bits,0,strlen($bits)-strlen($bits)%8),8) as $octet)$key.=chr(bindec($octet));
  $counter=pack('N2',intdiv($step,4294967296),$step%4294967296);
  $digest=hash_hmac('sha1',$counter,$key,true);$offset=ord($digest[19])&15;
  $num=(unpack('N',substr($digest,$offset,4))[1]&0x7fffffff)%1000000;
  return str_pad((string)$num,6,'0',STR_PAD_LEFT);
 }
 public static function verifyTotp(string $secret,string $code,?int $now=null):bool {
  if(!preg_match('/^[0-9]{6}$/D',$code))return false;
  $step=intdiv($now??time(),30);foreach([-1,0,1] as $delta)if($step+$delta>=0&&hash_equals(self::totp($secret,$step+$delta),$code))return true;
  return false;
 }
 public static function requireSession(array $session):array {
  $authenticatedAt=$session['platform_authenticated_at']??null;
  $now=time();
  if(($session['platform_2fa']??false)!==true
   ||!is_int($session['platform_admin_id']??null)||$session['platform_admin_id']<1
   ||!in_array($session['platform_role']??null,['owner','operator','auditor'],true)
   ||!is_int($authenticatedAt)||$authenticatedAt>$now||$authenticatedAt<=$now-3600)
   throw new \RuntimeException('PLATFORM_UNAUTHENTICATED');
  return ['id'=>$session['platform_admin_id'],'role'=>$session['platform_role']];
 }
 public static function lockOwner(\PDO $db,int $id):void {
  if(!$db->inTransaction())throw new \LogicException('TRANSACTION_REQUIRED');
  $q=$db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=? FOR UPDATE');
  $q->execute([$id]);
  $admin=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$admin||!(bool)$admin['enabled']||$admin['role']!=='owner')throw new \RuntimeException('FORBIDDEN');
 }
 public static function login(\PDO $db,string $email,string $password,string $code):array {
  $email=strtolower(trim($email));if(strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)>1024)throw new \RuntimeException('INVALID_CREDENTIALS');
  $db->beginTransaction();try {
   $q=$db->prepare('SELECT * FROM platform_administrators WHERE email=? FOR UPDATE');$q->execute([$email]);$row=$q->fetch(\PDO::FETCH_ASSOC);
   if(!$row||!(bool)$row['enabled']||($row['locked_until']!==null&&strtotime($row['locked_until'].' UTC')>time()))throw new \RuntimeException('INVALID_CREDENTIALS');
   $ok=password_verify($password,(string)$row['password_hash'])&&self::verifyTotp(self::decryptSecret((string)$row['totp_secret_ciphertext']),$code);
   if(!$ok){$attempts=(int)$row['failed_attempts']+1;$lock=$attempts>=5?gmdate('Y-m-d H:i:s',time()+900):null;$u=$db->prepare('UPDATE platform_administrators SET failed_attempts=?,locked_until=? WHERE id=?');$u->execute([$attempts,$lock,$row['id']]);$db->commit();throw new \RuntimeException('INVALID_CREDENTIALS');}
   $u=$db->prepare('UPDATE platform_administrators SET failed_attempts=0,locked_until=NULL,last_login_at=UTC_TIMESTAMP() WHERE id=?');$u->execute([$row['id']]);
   $a=$db->prepare('INSERT INTO platform_admin_audit(admin_id,event) VALUES(?,?)');$a->execute([$row['id'],'LOGIN_SUCCESS']);$db->commit();return ['id'=>(int)$row['id'],'role'=>(string)$row['role']];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
