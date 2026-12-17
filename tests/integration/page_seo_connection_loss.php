<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||
 !preg_match('/^mysql:host=(?:mysql|127\.0\.0\.1);port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',(string)getenv('AIVISIORY_DSN')))exit(77);
final class DisconnectedWriter extends PDO {
 public PDO $observer;
 public string $phase;
 public int $project;
 public function commit():bool{
  if(!$this->inTransaction()||(int)$this->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$this->project)->fetchColumn()!==1)throw new LogicException('EXPECTED_PENDING_INSERT');
  if($this->phase==='after')parent::commit();
  // The observer closes only this dedicated writer on the disposable test instance.
  $id=(int)$this->query('SELECT CONNECTION_ID()')->fetchColumn();
  if($id<=0)throw new LogicException('INVALID_ID');
  $this->observer->exec('KILL CONNECTION '.$id);
  if($this->phase==='before')return parent::commit();
  $this->query('SELECT 1');
  throw new LogicException('EXPECTED_DISCONNECT');

 }
}
$url='https://large.example/commit';
$input=['url'=>$url,'html'=>'<html><head><title>Commit</title></head><body><h1>Test</h1></body></html>'];
$f=new LargeDatasetFixture();$db=$f->db;$passed=[];
try{
 foreach(['before','after'] as $i=>$phase){
  $p=$f->projects[$i];
  $urlForProject=$i===0?$url:'https://second.example/commit';
  $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$urlForProject,hash('sha256',$urlForProject,true)]);
  $uid=(int)$db->lastInsertId();$key=bin2hex(random_bytes(16));
  $writer=new DisconnectedWriter(getenv('AIVISIORY_DSN'),getenv('AIVISIORY_DB_USER')?:'',getenv('AIVISIORY_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
  $writer->observer=$db;$writer->phase=$phase;$writer->project=$p;
  try{
   Store::save($writer,$f->tenant,$f->user,$p,'page_seo',array_replace($input,['url'=>$urlForProject]),$key,'en',$uid);
   throw new LogicException('EXPECTED_DATABASE_ERROR');
  }catch(PDOException $e){
   if(!in_array($e->errorInfo[1]??null,[2006,2013,4031],true))throw $e;
  }
  $count=static fn()=>(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn();
  if($count()!==$i)throw new LogicException('UNEXPECTED_PERSISTENCE');
  $write=static fn()=>Store::save($db,$f->tenant,$f->user,$p,'page_seo',array_replace($input,['url'=>$urlForProject]),$key,'en',$uid);
  $retry=$write();$repeat=$write();
  if($retry['replayed']!==($i===1)||!$repeat['replayed']||$retry['report_id']!==$repeat['report_id']||$count()!==1)throw new LogicException('DUPLICATE_OR_MISSING');
  $passed[]=$phase;
 }
}finally{
 foreach($f->projects as $p)foreach(['service_runs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);
 $f->cleanup();
}
if($passed!==['before','after'])throw new LogicException('INCOMPLETE');
echo json_encode(['status'=>'PASS','mysql_disconnected_at'=>$passed,'reports_per_key_after_retry'=>1],JSON_THROW_ON_ERROR).PHP_EOL;
