<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Services/OfflineJobBatchWorker.php';require_once __DIR__.'/../../src/Services/OfflineJobCancellation.php';
use AIVisiory\Services\{MySqlOfflineJobRepository as Jobs,OfflineJobLifecycle as Life,OfflineJobQueue as Queue};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$db=\AIVisiory\Infrastructure\Db::connect();$user=random_int(100000000,2000000000);$project=random_int(100000000,2000000000);$tag=bin2hex(random_bytes(6));$processes=[];$total=7200;
$input=['url'=>'https://example.org/','target_keywords'=>['one'],'competitors'=>[['url'=>'https://competitor.org/','keywords'=>['two']]]];
try{
 for($i=0;$i<$total;$i++){$id='soak-'.$tag.'-'.$i;Jobs::create($db,$user,$project,Life::create($id,'content_gaps'));Queue::enqueue($db,$user,$project,$id,$input);}
 $start=microtime(true);$barrier=$start+.5;
 for($i=0;$i<4;$i++){$proc=proc_open([PHP_BINARY],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2));$code='<?php require "src/Db.php";require "src/Services/OfflineJobBatchWorker.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();$g=new \\AIVisiory\\Services\\OfflineServiceGateway("config/services.json");while(microtime(true)<'.var_export($barrier,true).')usleep(1000);$sum=0;$errors=0;for($i=0;$i<600;$i++){$r=\\AIVisiory\\Services\\OfflineJobBatchWorker::drain($db,$g,'.$user.','.$project.',50);$sum+=$r["succeeded"];$errors+=$r["failed_or_unresolved"];if($r["scanned"]===0)break;}echo json_encode(["success"=>$sum,"unresolved"=>$errors]);';fwrite($pipes[0],$code);fclose($pipes[0]);$processes[]=[$proc,$pipes];}
 $results=[];foreach($processes as [$proc,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException('worker failed '.$err);$results[]=json_decode($out,true,32,JSON_THROW_ON_ERROR);}$processes=[];
 $q=$db->prepare('SELECT status,COUNT(*) n FROM offline_analysis_jobs WHERE user_id=? AND project_id=? GROUP BY status');$q->execute([$user,$project]);$states=$q->fetchAll(PDO::FETCH_KEY_PAIR);
 $q=$db->prepare('SELECT COUNT(*) FROM offline_analysis_job_results WHERE user_id=? AND project_id=?');$q->execute([$user,$project]);$resultCount=(int)$q->fetchColumn();
 if((int)($states['SUCCEEDED']??0)!==$total||$resultCount!==$total||array_sum(array_column($results,'success'))!==$total||array_sum(array_column($results,'unresolved'))!==0)throw new RuntimeException('multiworker conservation failed '.json_encode($results));
 // Cancel and claim run concurrently. Exactly one transition can win.
 $id='race-'.$tag;Jobs::create($db,$user,$project,Life::create($id,'content_gaps'));Queue::enqueue($db,$user,$project,$id,$input);$barrier=microtime(true)+.4;$races=[];
 for($i=0;$i<2;$i++){$proc=proc_open([PHP_BINARY],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2));$expr=$i===0?'\\AIVisiory\\Services\\OfflineJobQueue::claim':'\\AIVisiory\\Services\\OfflineJobCancellation::cancel';$code='<?php require "src/Db.php";require "src/Services/OfflineJobCancellation.php";require "src/Services/OfflineJobQueue.php";$db=\\AIVisiory\\Infrastructure\\Db::connect();while(microtime(true)<'.var_export($barrier,true).')usleep(1000);try{'.$expr.'($db,'.$user.','.$project.','.var_export($id,true).');echo "WON";}catch(DomainException $e){echo "LOST";}';fwrite($pipes[0],$code);fclose($pipes[0]);$races[]=[$proc,$pipes];}
 $wins=0;foreach($races as [$proc,$pipes]){$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($proc)!==0)throw new RuntimeException('race failed '.$err);$wins+=$out==='WON'?1:0;}if($wins!==1)throw new RuntimeException('cancel/claim did not have one winner');
 file_put_contents(__DIR__.'/../../verification/v517/queue-soak.json',json_encode(['scope'=>'7200 local jobs,4 competing batch workers; bounded multiwave test, not production SLA certification','jobs'=>$total,'workers'=>$results,'seconds'=>microtime(true)-$start,'persisted_results'=>$resultCount,'cancel_claim_winners'=>$wins],JSON_PRETTY_PRINT));echo "PASS 7200 jobs,4 workers,no duplicate results,cancel/claim race\n";
}finally{
 foreach($processes as [$proc,$pipes]){proc_terminate($proc,9);foreach($pipes as $p)if(is_resource($p))fclose($p);proc_close($proc);}
 foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_jobs'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE user_id=? AND project_id=?')->execute([$user,$project]);
}
