<?php
declare(strict_types=1);
require_once __DIR__.'/support/LargeDatasetFixture.php';require_once __DIR__.'/../src/Services/OfflineJobQueue.php';require_once __DIR__.'/../src/Services/QueueHealth.php';
use AIVisiory\Services\{MySqlOfflineJobRepository as Jobs,OfflineJobLifecycle as Life,OfflineJobQueue as Queue};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$relative=getenv('AIVISIORY_SOAK_OUT')?:'verification/queue-lifecycle-2026-11-09';
if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$relative)||str_contains($relative,'..'))throw new RuntimeException('INVALID_OUTPUT');
$root=dirname(__DIR__);$directory=$root.'/'.$relative;
for($dir=$directory;$dir!==$root;$dir=dirname($dir))if(is_link($dir)||is_file($dir.'/receipt.json')||is_file($dir.'/ledger.json'))throw new RuntimeException('REFUSE_SEALED_OR_SYMLINK_OUTPUT');
$out=$directory.'/sustained.json';if(file_exists($out))throw new RuntimeException('NEW_PROOF_REQUIRED');
$raw=getenv('AIVISIORY_SOAK_SECONDS');if($raw===false)$raw='300';
if(!preg_match('/^[0-9]{2,3}$/D',$raw)||(int)$raw<60||(int)$raw>900)throw new RuntimeException('INVALID_SOAK_DURATION');$duration=(int)$raw;
$f=new LargeDatasetFixture();$db=$f->db;$user=$f->user;$project=$f->projects[0];$tag=bin2hex(random_bytes(6));$stop='/tmp/aivisiory-queue-soak-'.$tag.'.stop';$processes=[];$created=0;$bytes=0;$samples=[];$passed=false;$workers=[];$start=microtime(true);$peakBacklog=0;
$input=['url'=>'https://example.org/','target_keywords'=>['one'],'competitors'=>[['url'=>'https://competitor.org/','keywords'=>['two']]],'stress_padding'=>str_repeat('x',131072)];
try{
 for($i=0;$i<4;$i++){$proc=proc_open([PHP_BINARY,'-d','memory_limit=128M','tests/support/QueueSoakWorker_20261109.php',(string)$user,(string)$project,$stop,(string)$duration],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__));if(!is_resource($proc))throw new RuntimeException('WORKER_START_FAILED');fclose($pipes[0]);$processes[]=[$proc,$pipes];}
 $next=$start;
 while(microtime(true)-$start<$duration){
  if(microtime(true)>=$next){
   for($i=0;$i<16;$i++){$id='sustain-'.$tag.'-'.$created;Jobs::create($db,$user,$project,Life::create($id,'content_gaps'));Queue::enqueue($db,$user,$project,$id,$input);$created++;$bytes+=strlen(Queue::encodeInput($input));if($bytes>256*1024*1024)throw new RuntimeException('FIXTURE_VOLUME_BUDGET');}
   $q=$db->prepare('SELECT status,COUNT(*) n FROM offline_analysis_jobs WHERE user_id=? AND project_id=? GROUP BY status');$q->execute([$user,$project]);$counts=$q->fetchAll(PDO::FETCH_KEY_PAIR);$backlog=(int)($counts['VALIDATED']??0)+(int)($counts['RUNNING']??0);$peakBacklog=max($peakBacklog,$backlog);$samples[]=['seconds'=>round(microtime(true)-$start,2),'created'=>$created,'states'=>$counts];$next+=5;
  }usleep(50000);
 }
 touch($stop);
 foreach($processes as [$proc,$pipes]){$stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($proc);if($code!==0)throw new RuntimeException('SOAK_WORKER_FAILED');$workers[]=json_decode($stdout,true,16,JSON_THROW_ON_ERROR);}$processes=[];
 $q=$db->prepare('SELECT status,COUNT(*) n FROM offline_analysis_jobs WHERE user_id=? AND project_id=? GROUP BY status');$q->execute([$user,$project]);$states=$q->fetchAll(PDO::FETCH_KEY_PAIR);$q=$db->prepare('SELECT COUNT(*) FROM offline_analysis_job_results WHERE user_id=? AND project_id=?');$q->execute([$user,$project]);$results=(int)$q->fetchColumn();
 if((int)($states['SUCCEEDED']??0)!==$created||$results!==$created||array_sum(array_column($workers,'succeeded'))!==$created||array_sum(array_column($workers,'unresolved'))!==0)throw new RuntimeException('QUEUE_CONSERVATION_FAILED');
 $q=$db->prepare('SELECT snapshot_json FROM offline_analysis_jobs WHERE user_id=? AND project_id=?');$q->execute([$user,$project]);while($json=$q->fetchColumn()){$record=Life::decodeSnapshot($json);if($record['revision']!==3||$record['status']!=='SUCCEEDED')throw new RuntimeException('INVALID_FINAL_CHAIN');}
 $passed=true;
}finally{
 foreach($processes as [$proc,$pipes]){if(!is_resource($proc))continue;proc_terminate($proc,15);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($proc);}
 foreach(['offline_analysis_job_results','offline_analysis_job_large_inputs','offline_analysis_job_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE user_id=? AND project_id=?')->execute([$user,$project]);$f->cleanup();if(is_file($stop))unlink($stop);
 if(!is_dir(dirname($out)))mkdir(dirname($out),0775,true);file_put_contents($out,json_encode(['status'=>$passed?'PASS':'FAIL','scope'=>'Bounded sustained local supplied-data queue test; no provider calls, not production SLA/endurance certification','requested_seconds'=>$duration,'elapsed_seconds'=>round(microtime(true)-$start,2),'jobs'=>$created,'input_bytes_written'=>$bytes,'producer_peak_php_bytes'=>memory_get_peak_usage(true),'peak_sampled_backlog'=>$peakBacklog,'workers'=>$workers,'samples'=>$samples,'own_fixtures_cleaned'=>true],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL);
}
echo json_encode(['status'=>'PASS','jobs'=>$created,'seconds'=>$duration,'workers'=>4]).PHP_EOL;
