<?php
declare(strict_types=1);
require_once __DIR__.'/support/LargeDatasetFixture.php';require_once __DIR__.'/../src/DataLifecycle/AccountErasure.php';
use AIVisiory\DataLifecycle\AccountErasure as Account;
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$u=$f->user;$p=$f->projects[0];$file='/tmp/aivisiory-account-race-'.bin2hex(random_bytes(6)).'.json';$children=[];$checks=0;
function closureRaceCheck(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
try{
 $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash('LocalAccountRace-Only!',PASSWORD_DEFAULT),$u]);$q=$db->prepare('SELECT email FROM users WHERE id=?');$q->execute([$u]);$email=$q->fetchColumn();$plan=Account::preview($db,$u);closureRaceCheck($plan['blocked']===[],'ready before writer');file_put_contents($file,json_encode(['tenant'=>$f->tenant,'user'=>$u,'project'=>$p,'email'=>$email,'hash'=>$plan['sha256']]));chmod($file,0600);
 $writer=proc_open([PHP_BINARY,'tests/support/AccountClosureRaceWorker_20261109.php','monitor',$file],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$wp,dirname(__DIR__));$children[]=[$writer,$wp];stream_set_timeout($wp[1],10);closureRaceCheck(trim((string)fgets($wp[1]))==='LOCKED','protected writer inserted uncommitted monitor');
 $closer=proc_open([PHP_BINARY,'tests/support/AccountClosureRaceWorker_20261109.php','close',$file],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$cp,dirname(__DIR__));$children[]=[$closer,$cp];fclose($cp[0]);usleep(200000);closureRaceCheck(proc_get_status($closer)['running'],'closure waits for access writer');fwrite($wp[0],"COMMIT\n");fclose($wp[0]);$result=trim(stream_get_contents($cp[1]));closureRaceCheck($result==='DELETION_PLAN_CHANGED','new monitor invalidates prior confirmation');
 foreach([[$writer,$wp],[$closer,$cp]] as [$proc,$pipes]){foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);closureRaceCheck(proc_close($proc)===0,'race actor exited');}$children=[];
 $q=$db->prepare('SELECT deleted_at FROM users WHERE id=?');$q->execute([$u]);closureRaceCheck($q->fetchColumn()===null,'account was not closed');$current=Account::preview($db,$u);closureRaceCheck(in_array('ACTIVE_MONITORING',$current['blocked'],true),'fresh preview reports monitor');
}finally{
 foreach($children as [$proc,$pipes]){proc_terminate($proc,9);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($proc);}
 $db->prepare('DELETE FROM service_monitor_rules WHERE user_id=?')->execute([$u]);$scope=hash_hmac('sha256','erase-account:'.$u."\0account",(string)getenv('AIVISIORY_RATE_SECRET'));$db->prepare('DELETE FROM account_action_limits WHERE scope_hash=?')->execute([$scope]);$f->cleanup();if(is_file($file))unlink($file);
}
echo "PASS $checks account-closure/protected-writer race checks; shared data preserved\n";
