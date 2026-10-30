<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Seo/SeoRuntimeGate.php';
// Do not claim a queued job when the PHP runtime cannot execute an HTML check.
try { \AIVisiory\Seo\SeoRuntimeGate::assertReady(); } catch (\RuntimeException $e) {
 fwrite(STDERR, "SEO_RUNTIME_UNAVAILABLE: enable DOM, mbstring and cURL before starting the worker\n");
 exit(78);
}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Seo/SeoJobQueue.php';require_once __DIR__.'/../src/Seo/PageCheckHistory.php';require_once __DIR__.'/../src/Seo/SafePageFetcher.php';require_once __DIR__.'/../src/Seo/PageReportPipeline.php';require_once __DIR__.'/../src/Seo/PageScore.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Seo\SeoJobQueue;use AIVisiory\Seo\PageCheckHistory;use AIVisiory\Seo\SafePageFetcher;use AIVisiory\Seo\PageAnalyzer;use AIVisiory\Seo\PageScore;
$db=Db::connect();$slot=SeoJobQueue::acquireWorkerSlot($db,3);if($slot===null){echo "Worker capacity reached\n";exit;}register_shutdown_function(static function()use($db,$slot):void{try{SeoJobQueue::releaseWorkerSlot($db,$slot);}catch(Throwable $ignored){}});SeoJobQueue::reapExhausted($db);$token=bin2hex(random_bytes(32));$job=SeoJobQueue::claim($db,$token);if(!$job){echo "No pending jobs\n";exit;}
try {
 $q=$db->prepare('SELECT url FROM project_urls WHERE id=:u AND project_id=:p AND tenant_id=:t LIMIT 1');$q->execute(['u'=>$job['url_id'],'p'=>$job['project_id'],'t'=>$job['tenant_id']]);$url=$q->fetchColumn();if(!is_string($url))throw new RuntimeException('URL_NOT_FOUND');
 $page=SafePageFetcher::fetch($url);$report=\AIVisiory\Seo\PageReportPipeline::analyze($page['html'],$url,$page['status'],$page['http_capture']??null);
 // Fence the lease and commit history+completion together: stale workers cannot publish.
 $db->beginTransaction();
 try {
  SeoJobQueue::assertLease($db,(int)$job['id'],$token);
  $check=PageCheckHistory::save($db,(int)$job['tenant_id'],(int)$job['project_id'],(int)$job['url_id'],(int)$job['user_id'],$report);
  SeoJobQueue::finish($db,(int)$job['id'],$token,$check,null);
  $db->commit();
 } catch(Throwable $inner) {if($db->inTransaction())$db->rollBack();throw $inner;}echo "Completed job ".$job['id']."\n";
}catch(Throwable $e){error_log('SEO job '.$job['id'].' failed: '.get_class($e));if($db->inTransaction())$db->rollBack();
 try {SeoJobQueue::retryOrFail($db,(int)$job['id'],$token,(int)$job['attempts'],SeoJobQueue::isTemporary($e),SeoJobQueue::isTemporary($e)?'TEMPORARY_FAILURE':'PERMANENT_FAILURE');}
 catch(Throwable $ignored){error_log('SEO job recovery failed: '.get_class($ignored));}echo "Job failed or retry queued\n";}
