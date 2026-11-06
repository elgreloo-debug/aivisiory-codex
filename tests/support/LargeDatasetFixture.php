<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/ServiceWorkbench/LargeDataset.php';
final class LargeDatasetFixture {
 public \PDO $db;public int $tenant=0,$user=0,$other=0;public array $projects=[];
 public function __construct(){
  if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))throw new RuntimeException('DISPOSABLE_DATABASE_REQUIRED');
  $this->db=AIVisiory\Infrastructure\Db::connect();$db=$this->db;$tag=bin2hex(random_bytes(8));
  try{$db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['large-dataset fixture '.$tag]);$this->tenant=(int)$db->lastInsertId();
   foreach(['owner','reader'] as $role){$db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['large-'.$role.'-'.$tag.'@example.invalid']);$id=(int)$db->lastInsertId();if($role==='owner')$this->user=$id;else $this->other=$id;$db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$this->tenant,$id]);}
   foreach(['large.example','second.example'] as $host){$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$this->tenant,$host]);$p=(int)$db->lastInsertId();$this->projects[]=$p;foreach([$this->user,$this->other] as $id)$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$this->tenant,$p,$id]);}
  }catch(Throwable $e){$this->cleanup();throw $e;}
 }
 public function cleanup():void{
  $db=$this->db;if($db->inTransaction())$db->rollBack();
  foreach($this->projects as $p){foreach(['large_datasets','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$p]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$p]);}
  if($this->tenant){foreach(['data_legal_holds','data_deletion_events','tenant_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE tenant_id=?')->execute([$this->tenant]);}
  foreach([$this->user,$this->other] as $u)if($u)$db->prepare('DELETE FROM users WHERE id=?')->execute([$u]);if($this->tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$this->tenant]);
 }
}
