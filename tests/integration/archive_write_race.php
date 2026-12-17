<?php
declare(strict_types=1);
require_once 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
require_once 'src/ServiceWorkbench/Store.php';
require_once 'src/Dashboard/ProjectLifecycle.php';
use AIVisiory\ServiceWorkbench\Store;
use AIVisiory\Dashboard\ProjectLifecycle;
use AIVisiory\Infrastructure\Db;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
function verifyRace(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function saveRace(PDO $db,int $tenant,int $user,int $project,string $key):int{
 $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
 return Store::save($db,$tenant,$user,$project,'decline_detection',$data,$key)['report_id'];
}
if(isset($argv[1])){
 $db=Db::connect();
 $db->exec('SET SESSION innodb_lock_wait_timeout=8');
 echo $db->query('SELECT CONNECTION_ID()')->fetchColumn().PHP_EOL;
 try{saveRace($db,(int)$argv[1],(int)$argv[2],(int)$argv[3],$argv[4]);echo "SAVED\n";}
 catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;echo "FORBIDDEN\n";}
 exit;
}
$f=new LargeDatasetFixture();$db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];$child=null;
try{
 $key=bin2hex(random_bytes(16));$id=saveRace($db,$t,$u,$p,$key);
 $db->beginTransaction();
 $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP(),archived_by_user_id=? WHERE id=? AND tenant_id=?')->execute([$u,$p,$t]);
 $child=proc_open([PHP_BINARY,__FILE__,$t,$u,$p,bin2hex(random_bytes(16))],[1=>['pipe','w']],$pipes);
 $worker=(int)fgets($pipes[1]);
 $wait=$db->prepare('SELECT COUNT(*) FROM performance_schema.data_lock_waits w JOIN performance_schema.threads t ON t.THREAD_ID=w.REQUESTING_THREAD_ID WHERE t.PROCESSLIST_ID=?');
 for($n=0;$n<200;$n++){
  $wait->execute([$worker]);if($wait->fetchColumn())break;
  usleep(10000);
 }
 verifyRace($n<200,'writer must wait on project lock');
 $db->commit();
 $result=trim(stream_get_contents($pipes[1]));fclose($pipes[1]);
 $exit=proc_close($child);$child=null;
 verifyRace($exit===0&&$result==='FORBIDDEN','concurrent write returned '.$result);
 try{saveRace($db,$t,$u,$p,$key);throw new LogicException('archived replay');}
 catch(RuntimeException $e){verifyRace($e->getMessage()==='FORBIDDEN','replay rejection');}
 verifyRace(!$db->inTransaction(),'transaction leak');
 verifyRace((int)$db->query("SELECT COUNT(*) FROM service_runs WHERE project_id=$p")->fetchColumn()===1,'unexpected saved report');
 ProjectLifecycle::restore($db,$t,$u,$p);
 verifyRace(saveRace($db,$t,$u,$p,$key)===$id,'restore replay');
 verifyRace(saveRace($db,$t,$u,$p,bin2hex(random_bytes(16)))!==$id,'new analysis after restore');
 echo "PASS archive race, denial, rollback, restore and replay\n";
}finally{
 if($db->inTransaction())$db->rollBack();
 if(is_resource($child)){proc_terminate($child);proc_close($child);}
 foreach(['service_runs','project_lifecycle_events'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
 $f->cleanup();
}
