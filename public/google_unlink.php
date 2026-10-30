<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Auth.php';require_once __DIR__.'/../src/SensitiveActionGuard.php';require_once __DIR__.'/../src/Google/GoogleSignInRepository.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Auth\Auth;use AIVisiory\Security\SensitiveActionGuard;use AIVisiory\Google\GoogleSignInRepository;
Security::headers();header('Cache-Control: no-store');$secure=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';if(session_status()!==PHP_SESSION_ACTIVE)session_start(Security::sessionOptions($secure));
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
try{
 Security::requireCsrf($_POST['csrf']??null);SessionGuard::touch();$identity=SessionGuard::validate($_SESSION,time());
 $password=$_POST['password']??null;if(!is_string($password)||strlen($password)>1024)throw new RuntimeException('INVALID_PASSWORD');
 $db=Db::connect();$digests=SensitiveActionGuard::digests((int)$identity['tenant_id'],(int)$identity['user_id'],'google_unlink',(string)($_SERVER['REMOTE_ADDR']??''),(string)(getenv('AIVISIORY_RATE_SECRET')?:''));SensitiveActionGuard::check($db,$digests);$q=$db->prepare('SELECT u.password_hash FROM users u JOIN tenant_memberships tm ON tm.user_id=u.id WHERE u.id=:u AND tm.tenant_id=:t AND tm.revoked_at IS NULL');$q->execute(['u'=>$identity['user_id'],'t'=>$identity['tenant_id']]);$hash=$q->fetchColumn();
 if(!Auth::verify($password,is_string($hash)?$hash:null)){SensitiveActionGuard::record($db,$digests,false);throw new RuntimeException('INVALID_PASSWORD');}SensitiveActionGuard::record($db,$digests,true);
 GoogleSignInRepository::unlink($db,(int)$identity['tenant_id'],(int)$identity['user_id']);
 header('Location: /aivisiory/account-security',true,303);exit;
}catch(Throwable $e){error_log('Google unlink failed: '.get_class($e));http_response_code(403);header('Content-Type: text/plain; charset=UTF-8');echo 'Не удалось отключить Google. Проверьте пароль и повторите попытку.';}
