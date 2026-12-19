<?php
declare(strict_types=1);
use AIVisiory\Account\MailOutbox;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Security\Security;

// Test-only CLI peer. The workflow discards the entire MySQL service at job end.
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true'||getenv('AIVISIORY_ENV')!=='test'
 ||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('DASHBOARD_ADDRESS')!=='127.0.0.1:8123'
 ||getenv('AIVISIORY_DSN')!=='mysql:host=127.0.0.1;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4'
 ||getenv('AIVISIORY_PUBLIC_URL')!=='http://127.0.0.1:8123/aivisiory')exit(77);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/Account/MailOutbox.php';
function ensurePath(bool $ok,string $stage):void {
 if(!$ok)throw new RuntimeException($stage);
}
$folder=realpath((string)getenv('PATH_SESSIONS'));
ensurePath($folder!==false && str_starts_with($folder,sys_get_temp_dir().'/') && is_dir($folder),'session directory');
session_save_path($folder);
session_cache_limiter('');
$db=Db::connect();
$tag=bin2hex(random_bytes(8));
$email="client-$tag@example.invalid";
$host="site-$tag.example";
fwrite(STDOUT,json_encode(['email'=>$email,'password'=>bin2hex(random_bytes(20)),'host'=>$host],JSON_THROW_ON_ERROR)."\n");
while(($line=fgets(STDIN))!==false&&trim($line)!=='stop'){
 [$action,$value]=array_pad(explode(' ',trim($line),2),2,'');
 $q=$db->prepare('SELECT u.id, u.email_verified_at, m.tenant_id FROM users u JOIN tenant_memberships m ON u.id=m.user_id WHERE u.email=? AND m.revoked_at IS NULL');
 $q->execute([$email]);
 $rows=$q->fetchAll(PDO::FETCH_ASSOC);
 ensurePath(count($rows)===1,'personal account');
 $user=(int)$rows[0]['id'];$tenant=(int)$rows[0]['tenant_id'];
 if($action==='mail'){
  ensurePath($rows[0]['email_verified_at']===null,'premature confirmation');
  $q=$db->prepare('SELECT payload_ciphertext FROM account_mail_outbox WHERE user_id=?');
  $q->execute([$user]);$messages=$q->fetchAll(PDO::FETCH_COLUMN);
  ensurePath(count($messages)===1,'verification outbox count');
  $message=MailOutbox::decode($messages[0]);
  $url=trim(substr($message['text'],strrpos($message['text'],"\n")+1));
  ensurePath($message['to']===$email&&str_starts_with($url,getenv('AIVISIORY_PUBLIC_URL').'/verify-email?'),'verification URL');
  fwrite(STDOUT,$url."\n");continue;
 }
 ensurePath($rows[0]['email_verified_at']!==null,'missing verification');
 if($action==='verified'){fwrite(STDOUT,"yes\n");continue;}
 $q=$db->prepare('SELECT p.id FROM projects p JOIN project_memberships m ON m.tenant_id=p.tenant_id AND m.project_id=p.id WHERE p.tenant_id=? AND p.hostname=? AND m.user_id=? AND m.revoked_at IS NULL');
 $q->execute([$tenant,$host,$user]);$projects=$q->fetchAll(PDO::FETCH_COLUMN);
 ensurePath(count($projects)===1,'project ownership');
 $project=(int)$projects[0];
 switch($action){
  case 'project':fwrite(STDOUT,$project."\n");break;
  case 'expire':
   ensurePath(preg_match('/^[a-zA-Z0-9,-]{22,128}$/D',$value)===1,'test session format');
   session_id($value);
   ensurePath(session_start(Security::sessionOptions(false)),'session start');
   ensurePath(($_SESSION['user_id']??0)===$user&&($_SESSION['tenant_id']??0)===$tenant,'session ownership');
   $_SESSION['authenticated_at']=time()-1900;
   $_SESSION['last_seen_at']=time()-1801;
   ensurePath(session_write_close(),'session expiry');
   fwrite(STDOUT,"expired\n");break;
  case 'reports':
   $q=$db->prepare('SELECT id,source,service_id FROM service_runs WHERE tenant_id=? AND user_id=? AND project_id=? ORDER BY id');
   $q->execute([$tenant,$user,$project]);
   fwrite(STDOUT,json_encode($q->fetchAll(PDO::FETCH_ASSOC),JSON_THROW_ON_ERROR)."\n");break;
  default:throw new LogicException('Unexpected command');
 }
}
