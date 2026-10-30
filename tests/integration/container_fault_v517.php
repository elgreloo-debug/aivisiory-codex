<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Services/JobSupervisor.php';
use AIVisiory\Services\{MySqlOfflineJobRepository as J,OfflineJobLifecycle as L,OfflineJobQueue as Q,OfflineJobRunner as R,OfflineServiceGateway as G};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
[$file,$action,$tag]=$argv;if(!preg_match('/^[a-f0-9]{12}$/D',$tag))exit(2);$db=\AIVisiory\Infrastructure\Db::connect();$u=1900000001;$p=1900000001;$id='fault-'.$tag;
if($action==='seed'){J::create($db,$u,$p,L::create($id,'content_gaps'));Q::enqueue($db,$u,$p,$id,['url'=>'https://example.org/','target_keywords'=>['one'],'competitors'=>[['url'=>'https://competitor.org/','keywords'=>['two']]]]);}
elseif($action==='run'){\AIVisiory\Services\JobSupervisor::runWithTrustedCommand($db,$u,$p,$id,120,[PHP_BINARY,'-r','sleep(110);']);}
elseif($action==='inspect'){echo json_encode(J::read($db,$u,$p,$id));}
elseif($action==='recover'){
 $r=J::read($db,$u,$p,$id);if($r['status']!=='RUNNING')throw new RuntimeException('expected interrupted running');
 // Orchestrator invokes this only after Docker confirms the entire dedicated container is stopped.
 J::advance($db,$u,$p,$id,2,'FAILED','CONFIRMED_TEST_CONTAINER_STOP');
 $next=$id.'-next';J::create($db,$u,$p,L::create($next,'content_gaps'));Q::enqueue($db,$u,$p,$next,['url'=>'https://example.org/','target_keywords'=>['one'],'competitors'=>[['url'=>'https://competitor.org/','keywords'=>['two']]]]);
 $r=R::runQueued($db,new G('config/services.json'),$u,$p,$next);if(J::read($db,$u,$p,$next)['status']!=='SUCCEEDED')throw new RuntimeException('restart failed');echo 'PASS confirmed failure and fresh worker recovery';
}elseif($action==='cleanup'){$q=$db->prepare('DELETE FROM offline_analysis_jobs WHERE user_id=? AND project_id=? AND job_id IN (?,?)');$q->execute([$u,$p,$id,$id.'-next']);}
