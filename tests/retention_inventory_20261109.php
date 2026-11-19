<?php
declare(strict_types=1);
require_once __DIR__.'/support/LargeDatasetFixture.php';require_once __DIR__.'/../src/DataLifecycle/RetentionInventory.php';require_once __DIR__.'/../src/DataLifecycle/ProjectErasure.php';
use AIVisiory\DataLifecycle\{RetentionInventory as Inventory,ProjectErasure};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$table='retention_probe_'.bin2hex(random_bytes(6));$created=false;$n=0;
function retentionCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 $base=Inventory::inspect($db);retentionCheck($base['read_only']&&!$base['deletes_data']&&!$base['authorizes_automatic_retention'],'inventory never authorizes deletion');$by=array_column($base['tables'],null,'table');retentionCheck($by['service_runs']['project_policy']==='CONFIRMED_PROJECT_PURGE','report policy classified');retentionCheck($by['offline_job_billing_links']['project_policy']==='PROTECTED','financial links protected');retentionCheck($by['users']['account_policy']==='PSEUDONYMIZE_LOGIN','account closure correctly scoped');
 foreach($base['tables'] as $row)retentionCheck($row['automatic_duration_approved']===null,'business/legal approval not inferred');
 $db->exec('CREATE TABLE `'.$table.'`(project_id BIGINT NOT NULL,user_id BIGINT NOT NULL,marker INT NOT NULL) ENGINE=InnoDB');$created=true;$db->prepare('INSERT INTO `'.$table.'` VALUES(?,?,7)')->execute([$f->projects[0],$f->user]);$after=Inventory::inspect($db);$by=array_column($after['tables'],null,'table');retentionCheck(in_array($table,$after['unreviewed_project_tables'],true)&&$by[$table]['account_policy']==='RETENTION_REVIEW_REQUIRED','new scoped table requires review');retentionCheck((int)$db->query('SELECT marker FROM `'.$table.'`')->fetchColumn()===7,'inventory preserves records');
 $plan=ProjectErasure::preview($db,$f->tenant,$f->user,$f->projects[0]);retentionCheck(in_array('SCHEMA_NOT_REVIEWED',$plan['blocked'],true),'unknown schema blocks project purge');
 $db->beginTransaction();try{Inventory::inspect($db);throw new LogicException('nested accepted');}catch(LogicException $e){retentionCheck($e->getMessage()==='INVENTORY_REQUIRES_OWN_SNAPSHOT'&&$db->inTransaction(),'caller transaction preserved');}finally{$db->rollBack();}
}finally{if($db->inTransaction())$db->rollBack();if($created)$db->exec('DROP TABLE `'.$table.'`');$f->cleanup();}
echo "PASS $n retention inventory/read-only/new-schema checks; probe table and fixtures removed\n";
