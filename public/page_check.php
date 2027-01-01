<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Seo/PageReportPipeline.php';require_once __DIR__.'/../src/Seo/SafePageFetcher.php';require_once __DIR__.'/../src/Seo/PageCheckHistory.php';require_once __DIR__.'/../src/Seo/PageScore.php';require_once __DIR__.'/../src/Seo/PageCheckLimiter.php';require_once __DIR__.'/../src/Seo/SeoRuntimeGate.php';require_once __DIR__.'/../src/Seo/TrustedVisibleText.php';require_once __DIR__.'/../src/Seo/ProjectTextSnapshotRepository.php';require_once __DIR__.'/../src/Seo/ProjectLinkSnapshotRepository.php';require_once __DIR__.'/../src/Seo/TrustedInternalLinks.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Seo\PageAnalyzer;use AIVisiory\Seo\SafePageFetcher;use AIVisiory\Seo\PageCheckHistory;use AIVisiory\Seo\PageScore;use AIVisiory\Seo\PageCheckLimiter;
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
use AIVisiory\Dashboard\ProjectRepository;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{
 $db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$urlId=filter_var($_POST['url_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project||!$urlId)throw new \InvalidArgumentException('INVALID_SELECTION');
 $active=ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$project);
 if(!$active||!Security::urlAccess($db,$identity['tenant_id'],$project,$urlId))throw new \RuntimeException('FORBIDDEN');
 $q=$db->prepare('SELECT url FROM project_urls WHERE id=:id AND project_id=:p AND tenant_id=:t LIMIT 1');$q->execute(['id'=>$urlId,'p'=>$project,'t'=>$identity['tenant_id']]);$url=$q->fetchColumn();if(!is_string($url)||strcasecmp((string)parse_url($url,PHP_URL_HOST),$active['hostname'])!==0)throw new \RuntimeException('FORBIDDEN');
 \AIVisiory\Seo\SeoRuntimeGate::assertReady();
 PageCheckLimiter::reserve($db,$identity['tenant_id'],$identity['user_id'],$urlId);
 // Release the PHP session lock before a potentially slow remote HTTP request.
 session_write_close();
 $page=SafePageFetcher::fetch($url,true);$report=\AIVisiory\Seo\PageReportPipeline::fromPageCheck($page,$url);
 $checkId=PageCheckHistory::save($db,$identity['tenant_id'],$project,$urlId,$identity['user_id'],$report);
 // Best-effort secondary evidence: never let a snapshot failure falsify a saved check.
 // Both the page URL and project membership are rechecked inside the repository INSERT.
 $snapshotSaved=false;$linkSnapshotSaved=false;
 if($report['source']!=='HTTP_STATUS_ONLY'){
 try {
  $visibleText=\AIVisiory\Seo\TrustedVisibleText::extract($page['html']);
  if($visibleText!=='' && strlen($visibleText)<=200000){
   \AIVisiory\Seo\ProjectTextSnapshotRepository::storeAnalyzedText($db,$identity['tenant_id'],$project,$identity['user_id'],$urlId,$report,$visibleText);
   $snapshotSaved=true;
  }
 } catch(\Throwable $snapshotError){error_log('SEO_SNAPSHOT_WRITE_FAILED: '.get_class($snapshotError));}
 try {
  $links=\AIVisiory\Seo\TrustedInternalLinks::extract($page['html'],$url,$page['effective_url']);
  \AIVisiory\Seo\ProjectLinkSnapshotRepository::store($db,$identity['tenant_id'],$project,$identity['user_id'],$urlId,$report,$links);
  $linkSnapshotSaved=true;
 } catch(\Throwable $linkError){error_log('SEO_LINK_SNAPSHOT_WRITE_FAILED: '.get_class($linkError));}
 }
 // Only an explicit request for the batch form can receive the public page copy.
 // Never include headers, cookies or error pages. The copy is not stored in the report.
 $batch=[];
 if(($_POST['batch_copy']??null)==='1'&&$report['source']==='LIVE_HTML'&&$page['status']<300
    &&($page['effective_url']??'')===$url&&mb_check_encoding($page['html'],'UTF-8')
    &&strlen(json_encode(['html'=>$page['html']],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))<=1048576){
  $batch['batch_html']=$page['html'];
 }
 echo json_encode($batch+['link_snapshot_saved'=>$linkSnapshotSaved,'status'=>'SAVED_CHECK','charged'=>false,'saved'=>true,'snapshot_saved'=>$snapshotSaved,'check_id'=>$checkId,'report'=>$report],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}catch(\InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(\RuntimeException $e){if($e->getMessage()==='SEO_RUNTIME_UNAVAILABLE'){http_response_code(503);header('Retry-After: 3600');echo json_encode(['error'=>'SEO_RUNTIME_UNAVAILABLE']);}elseif($e->getMessage()==='SEO_CHECK_RATE_LIMIT'){http_response_code(429);header('Retry-After: 900');echo json_encode(['error'=>'SEO_CHECK_RATE_LIMIT']);}else{$code=Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>$code===500?'CHECK_UNAVAILABLE':$e->getMessage()]);}}
catch(\Throwable $e){$code=Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>$code===500?'CHECK_UNAVAILABLE':$e->getMessage()]);}
