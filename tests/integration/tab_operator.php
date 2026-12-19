<?php
declare(strict_types=1);
use AIVisiory\Platform\PlatformAuth;
use AIVisiory\Infrastructure\Db;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
 ||getenv('AIVISIORY_DSN')!=='mysql:host=127.0.0.1;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4')exit(77);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Platform/PlatformAuth.php';
require_once __DIR__.'/../backlink_chain.php';
$db=Db::connect();
$role=($argv[1]??'')==='owner'?'owner':'operator';
$email='tabs-'.bin2hex(random_bytes(8)).'@example.invalid';
$password=bin2hex(random_bytes(24));
$secret='';
for($i=0;$i<32;$i++)$secret.='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[random_int(0,31)];
$db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role,enabled) VALUES(?,?,?,?,1)")
 ->execute([$email,password_hash($password,PASSWORD_DEFAULT),PlatformAuth::encryptSecret($secret),$role]);
$id=(int)$db->lastInsertId();
try{
 echo json_encode(['email'=>$email,'password'=>$password,'input'=>linkChain(0)],JSON_THROW_ON_ERROR)."\n";
 while(($line=fgets(STDIN))!==false&&trim($line)!=='stop'){
  switch(trim($line)){
   case 'assignments':
    $q=$db->prepare("SELECT action FROM operator_project_events WHERE actor_id=? ORDER BY id");
    $q->execute([$id]);echo implode(',',$q->fetchAll(PDO::FETCH_COLUMN))."\n";break;
   case 'revocations':
    $q=$db->prepare("SELECT event FROM platform_admin_audit WHERE admin_id=? AND event IN ('SESSION_DISABLED','SESSION_ROLE_CHANGED') ORDER BY id");
    $q->execute([$id]);echo implode(',',$q->fetchAll(PDO::FETCH_COLUMN))."\n";break;
   case 'code':echo PlatformAuth::totp($secret,intdiv(time(),30))."\n";break;
   case 'change':
    $q=$db->prepare("UPDATE platform_administrators SET role='auditor' WHERE id=? AND role='operator'");
    $q->execute([$id]);echo $q->rowCount()."\n";break;
   case 'disable':
    $q=$db->prepare('UPDATE platform_administrators SET enabled=0 WHERE id=?');
    $q->execute([$id]);echo $q->rowCount()."\n";break;
   case 'audit':
    $q=$db->prepare("SELECT COUNT(*) FROM platform_admin_audit WHERE admin_id=? AND event='LOGIN_SUCCESS'");
    $q->execute([$id]);echo $q->fetchColumn()."\n";break;
   default:throw new LogicException('Unexpected fixture command');
  }
 }
}finally{
 $db->prepare('DELETE FROM platform_admin_audit WHERE admin_id=?')->execute([$id]);
 $db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$id]);
}
