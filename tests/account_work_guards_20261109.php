<?php
declare(strict_types=1);
require_once __DIR__.'/support/LargeDatasetFixture.php';require_once __DIR__.'/../src/DataLifecycle/AccountErasure.php';require_once __DIR__.'/../src/DataLifecycle/View.php';require_once __DIR__.'/../src/ServiceWorkbench/BatchImport.php';
use AIVisiory\DataLifecycle\{AccountErasure as Account,View};use AIVisiory\ServiceWorkbench\BatchImport as Import;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$user=$f->user;$n=0;$pass='LocalLifecycleFixture-Only!';
function accountGuard(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function accountDenied(callable $fn,string $code):void{try{$fn();throw new LogicException('accepted blocked account');}catch(DomainException $e){accountGuard($e->getMessage()===$code,'expected '.$code);}}
try{
 $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($pass,PASSWORD_DEFAULT),$user]);$q=$db->prepare('SELECT email FROM users WHERE id=?');$q->execute([$user]);$email=$q->fetchColumn();$ready=Account::preview($db,$user);accountGuard($ready['blocked']===[],'shared owner can close with no active work');
 $import=Import::create($db,$f->tenant,$user,$p,'gsc',['start'=>'2026-10-01','end'=>'2026-10-31'],bin2hex(random_bytes(16)));
 $plan=Account::preview($db,$user);accountGuard(in_array('ACTIVE_WORK',$plan['blocked'],true)&&$plan['active_work']===1,'open batch import blocks closure');accountDenied(fn()=>Account::close($db,$user,$email,$pass,$ready['sha256'],bin2hex(random_bytes(16))),'DELETION_PLAN_CHANGED');accountDenied(fn()=>Account::close($db,$user,$email,$pass,$plan['sha256'],bin2hex(random_bytes(16))),'DELETION_BLOCKED');
 $q=$db->prepare('SELECT state FROM service_import_sessions WHERE id=?');$q->execute([$import['id']]);accountGuard($q->fetchColumn()==='OPEN','rejected closure preserves import');
 Import::cancel($db,$f->tenant,$user,$p,$import['id']);$ready=Account::preview($db,$user);accountGuard($ready['blocked']===[],'cancelled import permits fresh preview');
 $db->prepare("INSERT INTO service_monitor_rules(tenant_id,project_id,user_id,rule_key,source_service,rules_json,interval_seconds,is_active,next_due_at) VALUES(?,?,?,?,?,'[]',60,1,UTC_TIMESTAMP())")->execute([$f->tenant,$p,$user,'account-guard','metadata']);
 $plan=Account::preview($db,$user);accountGuard($plan['active_monitoring']===1&&in_array('ACTIVE_MONITORING',$plan['blocked'],true),'monitoring blocks closure');accountDenied(fn()=>Account::close($db,$user,$email,$pass,$plan['sha256'],bin2hex(random_bytes(16))),'DELETION_BLOCKED');
 foreach(['en','ru','uk','ua'] as $lang){$t=View::text($lang);accountGuard(isset($t['ACTIVE_MONITORING'])&&trim($t['ACTIVE_MONITORING'])!==''&&isset($t['ACTIVE_WORK']),'localized blockers '.$lang);}
 $db->prepare('UPDATE service_monitor_rules SET is_active=0 WHERE user_id=?')->execute([$user]);$ready=Account::preview($db,$user);accountGuard($ready['blocked']===[],'disabled monitoring permits closure');
 $result=Account::close($db,$user,$email,$pass,$ready['sha256'],bin2hex(random_bytes(16)));accountGuard($result['closed']===true,'confirmed fixture account closes');$q=$db->prepare('SELECT deleted_at,credentials_version FROM users WHERE id=?');$q->execute([$user]);$row=$q->fetch(PDO::FETCH_ASSOC);accountGuard($row['deleted_at']!==null&&(int)$row['credentials_version']===2,'credentials revoked');
 $q=$db->prepare('SELECT COUNT(*) FROM data_deletion_events WHERE scope=? AND subject_id=? AND action=?');$q->execute(['ACCOUNT',$user,'ACCOUNT_CLOSED']);accountGuard((int)$q->fetchColumn()===1,'one account audit');$q=$db->prepare('SELECT COUNT(*) FROM projects WHERE tenant_id=?');$q->execute([$f->tenant]);accountGuard((int)$q->fetchColumn()===2,'shared projects preserved');
}finally{
 foreach($f->projects as $project){$db->prepare('DELETE c FROM service_import_chunks c JOIN service_import_sessions s ON s.id=c.session_id WHERE s.project_id=?')->execute([$project]);$db->prepare('DELETE c FROM service_import_row_keys c JOIN service_import_sessions s ON s.id=c.session_id WHERE s.project_id=?')->execute([$project]);foreach(['service_import_sessions','service_monitor_rules'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);}
 $db->prepare("DELETE FROM data_deletion_events WHERE scope='ACCOUNT' AND subject_id=?")->execute([$user]);$scope=hash_hmac('sha256','erase-account:'.$user."\0account",(string)getenv('AIVISIORY_RATE_SECRET'));try{$db->prepare('DELETE FROM account_action_limits WHERE scope_hash=?')->execute([$scope]);}finally{$f->cleanup();}
}
echo "PASS $n account active-import/monitoring/confirmation/locale checks; fixture account only\n";
