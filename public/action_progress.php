<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Seo/PageCheckHistory.php';
require_once __DIR__.'/../src/Seo/ActionProgress.php';
require_once __DIR__.'/../src/Seo/ActionProgressRepository.php';
require_once __DIR__.'/../src/Seo/ActionReportFreshness.php';
require_once __DIR__.'/../src/Seo/StoredFactorCoverage.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Seo\PageCheckHistory;
use AIVisiory\Seo\ActionProgress;
use AIVisiory\Seo\ActionProgressRepository;
use AIVisiory\Seo\ActionReportFreshness;
use AIVisiory\Seo\StoredFactorCoverage;
Security::headers();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){
 header('Allow: GET, POST');http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;
}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 SessionGuard::touch();
 $identity=Security::requireIdentity($_SESSION);
 if($method==='POST')Security::requireCsrf($_POST['csrf']??null);
 $input=$method==='POST'?$_POST:$_GET;
 $ids=[];
 foreach(['project_id','url_id','check_id'] as $key){
  $raw=$input[$key]??null;
  if(!is_string($raw)&&!is_int($raw))throw new InvalidArgumentException('INVALID_SELECTION');
  $id=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($id===false)throw new InvalidArgumentException('INVALID_SELECTION');
  $ids[$key]=$id;
 }
 $db=Db::connect();
 $tenant=$identity['tenant_id'];$user=$identity['user_id'];$project=$ids['project_id'];$url=$ids['url_id'];
 if(!Security::projectAccess($db,$tenant,$user,$project)||!Security::urlAccess($db,$tenant,$project,$url))throw new RuntimeException('FORBIDDEN');
 $active=$db->prepare('SELECT id FROM projects WHERE tenant_id=? AND id=? AND archived_at IS NULL');
 $active->execute([$tenant,$project]);
 if(!$active->fetchColumn())throw new RuntimeException('FORBIDDEN');
 $stored=PageCheckHistory::reportById($db,$tenant,$project,$url,$ids['check_id']);
 if($stored===null){http_response_code(404);echo json_encode(['error'=>'REPORT_NOT_FOUND']);exit;}
 $report=$stored['report'];
 // Keep the original snapshot intact and support both action-plan layouts.
 if(!isset($report['action_plan'])&&is_array($report['actionable_summary']['action_plan']??null)){
  $report['action_plan']=$report['actionable_summary']['action_plan'];
 }
 // Legacy PageAnalyzer snapshots have checks but no precomputed action plan.
 // Rebuild only validated plans in memory, retaining the original evidence and identifiers.
 if(!array_key_exists('action_plan',$report)&&!isset($report['actionable_summary'])&&($report['source']??null)==='LIVE_HTML'){
  require_once __DIR__.'/../src/Seo/PageReportPresenter.php';
  try{
   \AIVisiory\Seo\PageReportIntegrity::validate($report);
   $report['action_plan']=\AIVisiory\Seo\PageReportPresenter::build($report)['action_plan'];
  }catch(InvalidArgumentException $invalid){/* Unsupported historical format. */}
 }
 require_once __DIR__.'/../src/Seo/A01Presentation.php';
 $lang=match($_GET['lang']??'en'){'ru'=>'ru','ua','uk'=>'uk',default=>'en'};
 $latest=ActionReportFreshness::latestCheckId($db,$tenant,$project,$url);
 $a01=\AIVisiory\Seo\A01Presentation::read($report,$latest===$ids['check_id'],$lang);
 if($method==='GET'&&($_GET['format']??null)==='a01-pdf'){
  if(!$a01){http_response_code(404);echo json_encode(['error'=>'A01_UNAVAILABLE']);exit;}
  require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
  $bytes=\AIVisiory\ServiceWorkbench\Pdf::a01($a01,$ids['check_id'],$lang);
  header('Content-Type: application/pdf');
  header('Content-Disposition: attachment; filename="A01-'.$ids['check_id'].'-'.$lang.'.pdf"');
  echo $bytes;exit;
 }
 if(!is_array($report['action_plan']??null)){
  http_response_code(409);echo json_encode(['error'=>'ACTION_PLAN_NOT_AVAILABLE']);exit;
 }
 $repo=new ActionProgressRepository($db);
 if($method==='POST'){
  $finding=$input['finding_id']??null;$status=$input['status']??null;
  if(!is_string($finding)||!is_string($status))throw new InvalidArgumentException('INVALID_ACTION');
  // Hold the membership and latest URL check locks through the progress write.
  $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
  $db->beginTransaction();
  try{
   Security::lockProjectAccess($db,$tenant,$user,$project);
   $lock=$db->prepare('SELECT u.id FROM project_urls u JOIN projects p ON p.tenant_id=u.tenant_id AND p.id=u.project_id WHERE u.tenant_id=? AND u.project_id=? AND u.id=? AND p.archived_at IS NULL FOR UPDATE');
   $lock->execute([$tenant,$project,$url]);
   if(!$lock->fetchColumn())throw new RuntimeException('FORBIDDEN');
   $last=$db->prepare('SELECT id FROM seo_page_checks WHERE tenant_id=? AND project_id=? AND url_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE');
   $last->execute([$tenant,$project,$url]);
   $latest=(int)$last->fetchColumn();
   ActionReportFreshness::requireLatest($ids['check_id'],$latest);
   $report=$repo->save($tenant,$project,$url,$user,$report,$finding,$status);
   $db->commit();
  }catch(Throwable $failure){
   if($db->inTransaction())$db->rollBack();
   throw $failure;
  }
 }else $report=ActionProgress::apply($report,$repo->load($tenant,$project,$url,$user));
 $checks=[];
 foreach($report['checks']??[] as $check){
  if(!is_array($check)||!is_string($check['id']??null)||!is_string($check['evidence']??null))continue;
  $checks[]=array_intersect_key($check,array_flip(['id','status','evidence','recommendation']));
 }
 echo json_encode(['status'=>'OK','check_id'=>$ids['check_id'],'latest_check_id'=>$latest,
  'snapshot'=>['url'=>$report['url']??'','checked_at'=>$stored['checked_at'],'checks'=>$checks],
  'action_plan'=>$report['action_plan'],'completion'=>$report['completion'],'a01'=>$a01,'factor_coverage'=>StoredFactorCoverage::read($report)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(\DomainException $e){http_response_code(409);echo json_encode(['error'=>'STALE_REPORT']);}
catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(Throwable $e){
 error_log('Action progress endpoint: '.get_class($e));
 $code=Security::errorCode($e);http_response_code($code===500?503:$code);
 echo json_encode(['error'=>$code===500?'ACTION_PROGRESS_UNAVAILABLE':($code===401?'UNAUTHENTICATED':'FORBIDDEN')]);
}
