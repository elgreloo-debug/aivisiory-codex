<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Services/ChildConnectionGuard.php';require_once __DIR__.'/../src/Services/OfflineWorkerLimits.php';require_once __DIR__.'/../src/Services/ProcessDeadline.php';
$child=$argc===3&&$argv[1]==='--bounded-child'&&preg_match('/^[a-f0-9]{64}$/D',$argv[2]);
if($argc!==1&&!$child){fwrite(STDERR,"INVALID_WORKER_OPTIONS\n");exit(2);}
require_once __DIR__.'/../src/Seo/SeoRuntimeGate.php';
// Do not claim a queued job when the PHP runtime cannot execute an HTML check.
try { \AIVisiory\Seo\SeoRuntimeGate::assertReady(); } catch (\RuntimeException $e) {
 fwrite(STDERR, "SEO_RUNTIME_UNAVAILABLE: enable DOM, mbstring and cURL before starting the worker\n");
 exit(78);
}
if(\AIVisiory\ServiceWorkbench\PilotLimits::enabled()&&!$child){
 $token=bin2hex(random_bytes(32));$result=\AIVisiory\Services\ProcessDeadline::run(\AIVisiory\Services\OfflineWorkerLimits::command(__FILE__,['--bounded-child',$token]),120,'',\AIVisiory\Services\ChildConnectionGuard::watch());
 echo \AIVisiory\Services\ChildConnectionGuard::output($result['stdout']);if($result['stderr']!=='')fwrite(STDERR,$result['stderr']);
 if(!$result['stop_confirmed']){fwrite(STDERR,"SEO_WORKER_STOP_UNCONFIRMED\n");exit(1);}
 if($result['guard_failed']){fwrite(STDERR,"SEO_WORKER_DEPENDENCY_REVIEW_REQUIRED\n");exit(1);}
 if($result['timed_out']||$result['exit_code']!==0){
  if($result['exit_code']===78)exit(78);
  require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Seo/SeoJobQueue.php';
  try{\AIVisiory\Seo\SeoJobQueue::stoppedWorker(\AIVisiory\Infrastructure\Db::connect(),$token,$result['timed_out']?'EXECUTION_TIMEOUT':'WORKER_EXITED_WITHOUT_RESULT');}catch(Throwable $e){fwrite(STDERR,"SEO_WORKER_RECOVERY_REQUIRED\n");}exit(1);
 }
 exit(0);
}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Seo/SeoJobQueue.php';require_once __DIR__.'/../src/Seo/PageCheckHistory.php';require_once __DIR__.'/../src/Seo/ProjectLinkSnapshotRepository.php';require_once __DIR__.'/../src/Seo/SafePageFetcher.php';require_once __DIR__.'/../src/Seo/PageReportPipeline.php';require_once __DIR__.'/../src/Seo/PageScore.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Seo\SeoJobQueue;use AIVisiory\Seo\PageCheckHistory;use AIVisiory\Seo\SafePageFetcher;use AIVisiory\Seo\PageAnalyzer;use AIVisiory\Seo\PageScore;
$db=Db::connect();if($child)\AIVisiory\Services\ChildConnectionGuard::announce($db);$slot=SeoJobQueue::acquireWorkerSlot($db,3);if($slot===null){echo "Worker capacity reached\n";exit;}register_shutdown_function(static function()use($db,$slot):void{try{SeoJobQueue::releaseWorkerSlot($db,$slot);}catch(Throwable $ignored){}});SeoJobQueue::reapExhausted($db);$token=$child?$argv[2]:bin2hex(random_bytes(32));$job=SeoJobQueue::claim($db,$token);if(!$job){echo "No pending jobs\n";exit;}
try {
 $q=$db->prepare('SELECT url FROM project_urls WHERE id=:u AND project_id=:p AND tenant_id=:t LIMIT 1');$q->execute(['u'=>$job['url_id'],'p'=>$job['project_id'],'t'=>$job['tenant_id']]);$url=$q->fetchColumn();if(!is_string($url))throw new RuntimeException('URL_NOT_FOUND');
 $page=SafePageFetcher::fetch($url,true);
 // Preserve the queue's transient retries. Publish the final response once.
 if($page['status']>=400&&(int)$job['attempts']<3){
  $error=new RuntimeException('HTTP_STATUS_'.$page['status']);
  if(SeoJobQueue::isTemporary($error))throw $error;
 }
 $report=\AIVisiory\Seo\PageReportPipeline::fromPageCheck($page,$url);
 // Fence the lease and commit history+completion together: stale workers cannot publish.
 $db->beginTransaction();
 try {
  SeoJobQueue::assertLease($db,(int)$job['id'],$token);
  $check=PageCheckHistory::save($db,(int)$job['tenant_id'],(int)$job['project_id'],(int)$job['url_id'],(int)$job['user_id'],$report);
  SeoJobQueue::finish($db,(int)$job['id'],$token,$check,null);
  $db->commit();
 } catch(Throwable $inner) {if($db->inTransaction())$db->rollBack();throw $inner;}
 // A lost lease cannot publish links. A late capture cannot replace a newer check.
 \AIVisiory\Seo\ProjectLinkSnapshotRepository::capture($db,(int)$job['tenant_id'],(int)$job['project_id'],
  (int)$job['user_id'],(int)$job['url_id'],$check,$report,$page);
 echo "Completed job ".$job['id']."\n";
}catch(Throwable $e){error_log('SEO job '.$job['id'].' failed: '.get_class($e));if($db->inTransaction())$db->rollBack();
 try {SeoJobQueue::retryOrFail($db,(int)$job['id'],$token,(int)$job['attempts'],SeoJobQueue::isTemporary($e),SeoJobQueue::isTemporary($e)?'TEMPORARY_FAILURE':'PERMANENT_FAILURE');}
 catch(Throwable $ignored){error_log('SEO job recovery failed: '.get_class($ignored));}echo "Job failed or retry queued\n";exit(1);}
