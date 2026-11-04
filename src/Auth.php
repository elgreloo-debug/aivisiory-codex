<?php
declare(strict_types=1);
namespace AIVisiory\Auth;
final class Auth {
 public static function validEmail(string $email): string { $email=trim($email); if(strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('INVALID_CREDENTIALS'); return strtolower($email); }
 public static function passwordHash(#[\SensitiveParameter] string $password): string { if(strlen($password)>1024 || preg_match_all('/./us',$password)<12)throw new \InvalidArgumentException('INVALID_PASSWORD'); $algorithm=defined('PASSWORD_ARGON2ID')?PASSWORD_ARGON2ID:PASSWORD_DEFAULT;if($algorithm===PASSWORD_BCRYPT&&strlen($password)>72)throw new \InvalidArgumentException('INVALID_PASSWORD');return password_hash($password,$algorithm); }
 public static function verify(#[\SensitiveParameter] string $password,#[\SensitiveParameter] ?string $hash):bool { return is_string($hash) && $hash!=='' && password_verify($password,$hash); }
 public static function login(\PDO $db,string $email,#[\SensitiveParameter] string $password,int $tenantId=0):array {
  if($tenantId<0 || strlen($password)>1024)throw new \RuntimeException('INVALID_CREDENTIALS');
  $email=self::validEmail($email);
  $sql='SELECT u.id,u.password_hash,u.email_verification_required,u.email_verified_at,u.credentials_version,tm.tenant_id FROM users u INNER JOIN tenant_memberships tm ON tm.user_id=u.id WHERE u.email=:email AND tm.revoked_at IS NULL AND u.deleted_at IS NULL';
  $args=['email'=>$email];if($tenantId>0){$sql.=' AND tm.tenant_id=:tenant';$args['tenant']=$tenantId;}
  $q=$db->prepare($sql.' ORDER BY tm.tenant_id LIMIT 1');$q->execute($args);$row=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$row || !self::verify($password,$row['password_hash']) || ((bool)$row['email_verification_required']&&$row['email_verified_at']===null))throw new \RuntimeException('INVALID_CREDENTIALS');
  return ['user_id'=>(int)$row['id'],'tenant_id'=>(int)$row['tenant_id'],'credentials_version'=>(int)$row['credentials_version']];
 }
 public static function establish(array $identity):void {if(session_status()!==PHP_SESSION_ACTIVE)throw new \RuntimeException('SESSION_REQUIRED');session_regenerate_id(true);$_SESSION=[];$_SESSION['user_id']=$identity['user_id'];$_SESSION['tenant_id']=$identity['tenant_id'];$_SESSION['credentials_version']=$identity['credentials_version']??1;$_SESSION['authenticated_at']=time();$_SESSION['last_seen_at']=time();$_SESSION['csrf']=bin2hex(random_bytes(32));}
 public static function logout():void {if(session_status()!==PHP_SESSION_ACTIVE)throw new \RuntimeException('SESSION_REQUIRED');$_SESSION=[];session_regenerate_id(true);}
}
