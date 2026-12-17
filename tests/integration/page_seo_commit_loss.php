<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||
 !preg_match('/^mysql:host=(?:mysql|127\.0\.0\.1);port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',(string)getenv('AIVISIORY_DSN')))exit(77);
final class LostReplyConnection extends PDO {
 public string $phase;
 public int $project;
 public function commit():bool{
  if(!$this->inTransaction()||(int)$this->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$this->project)->fetchColumn()!==1)throw new LogicException('EXPECTED_PENDING_INSERT');
  if($this->phase==='after')parent::commit();
  echo "INSERTED ".$this->phase."\n";fflush(STDOUT);
  // End only this disposable child without delivering Store::save's reply.
  exit(72);
 }
}
$url='https://large.example/commit';
$input=['url'=>$url,'html'=>'<html><head><title>Commit</title></head><body><h1>Test</h1></body></html>'];
if(($argv[1]??'')==='child'){
 [$phase,$tenant,$user,$project,$uid,$key]=json_decode(fgets(STDIN),true,16,JSON_THROW_ON_ERROR);
 if($phase==="after")$input["url"]="https://second.example/commit";
 $db=new LostReplyConnection(getenv('AIVISIORY_DSN'),getenv('AIVISIORY_DB_USER')?:'',getenv('AIVISIORY_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
 $db->phase=$phase;$db->project=$project;
 Store::save($db,$tenant,$user,$project,'page_seo',$input,$key,'en',$uid);
 exit(1);
}
$f=new LargeDatasetFixture();$db=$f->db;$proc=null;$passed=[];
try{
 foreach(['before','after'] as $i=>$phase){
  $p=$f->projects[$i];
  $urlForProject=$i===0?$url:'https://second.example/commit';
  $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$p,$urlForProject,hash('sha256',$urlForProject,true)]);
  $uid=(int)$db->lastInsertId();$key=bin2hex(random_bytes(16));
  $proc=proc_open([getenv('PHP_BIN')?:PHP_BINARY,__FILE__,'child'],[['pipe','r'],['pipe','w'],STDERR],$pipes);
  if(!is_resource($proc))throw new RuntimeException('CHILD_START');
  fwrite($pipes[0],json_encode([$phase,$f->tenant,$f->user,$p,$uid,$key],JSON_THROW_ON_ERROR)."\n");fclose($pipes[0]);
  stream_set_timeout($pipes[1],20);
  if(fgets($pipes[1])!=="INSERTED ".$phase."\n")throw new LogicException('COMMIT_POINT_NOT_REACHED');
  fclose($pipes[1]);if(proc_close($proc)!==72)throw new LogicException('UNEXPECTED_EXIT');
  $count=static fn()=>(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn();
  if($count()!==$i)throw new LogicException('UNEXPECTED_PERSISTENCE');
  $write=static fn()=>Store::save($db,$f->tenant,$f->user,$p,'page_seo',array_replace($input,['url'=>$urlForProject]),$key,'en',$uid);
  $retry=$write();$repeat=$write();
  if($retry['replayed']!==($i===1)||!$repeat['replayed']||$retry['report_id']!==$repeat['report_id']||$count()!==1)throw new LogicException('DUPLICATE_OR_MISSING');
  $passed[]=$phase;
 }
}finally{
 if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}
 foreach($f->projects as $p)foreach(['service_runs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE project_id=?")->execute([$p]);
 $f->cleanup();
}
if($passed!==['before','after'])throw new LogicException('INCOMPLETE');
echo json_encode(['status'=>'PASS','lost_response_at'=>$passed,'reports_per_key_after_retry'=>1],JSON_THROW_ON_ERROR).PHP_EOL;
