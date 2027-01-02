<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Seo/PageCheckHistory.php';require_once __DIR__.'/../src/Seo/ProjectScopedKeywordReport.php';require_once __DIR__.'/../src/Seo/ProjectComparisonReportStore.php';
require_once __DIR__.'/../src/Seo/ProjectLinkSnapshotRepository.php';require_once __DIR__.'/../src/Seo/ProjectGraphFactorIntegration.php';
require_once __DIR__.'/../src/Dashboard/DashboardLocalization.php';require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';require_once __DIR__.'/../src/Dashboard/ProjectComparisonView.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Dashboard\ProjectRepository;use AIVisiory\Dashboard\ProjectComparisonView;use AIVisiory\Seo\ProjectComparisonReportStore;
require_once __DIR__.'/../src/Seo/ComparisonPagePicker.php';
use AIVisiory\Seo\ComparisonPagePicker;
Security::headers();header('Cache-Control: no-store');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
if(($_SERVER['REQUEST_METHOD']??'')==='GET'){
 $locale=\AIVisiory\Dashboard\DashboardLocalization::locale($_GET['lang']??null);
 header('Content-Type: text/html; charset=UTF-8');
 $fragment=($_GET['comparison_fragment']??null)==='1'||($_GET['pick_fragment']??null)==='1';
 try{$db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);}
 catch(Throwable $e){
  if($fragment){http_response_code(Security::errorCode($e)===401?401:503);exit;}
  SessionGuard::pageFailure($e,$locale);
 }
 try{
  $tenant=$identity['tenant_id'];$user=$identity['user_id'];
  if(ProjectRepository::membershipRole($db,$tenant,$user)===null)throw new RuntimeException('FORBIDDEN');
  $grid=ProjectComparisonView::historyGrid($_GET,$locale);
  $modes=ProjectComparisonView::modes($locale);
  $pickGrid=ProjectComparisonView::pickerGrid($_GET,$locale);
  if($grid->fragment&&$pickGrid->fragment)throw new InvalidArgumentException('AMBIGUOUS_FRAGMENT');
  $positiveId=static function(string $key):?int {
   if(!isset($_GET[$key]))return null;
   $id=filter_var($_GET[$key],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if(!$id)throw new InvalidArgumentException('INVALID_SCOPE');
   return $id;
  };
  $projectId=$positiveId('project_id');
  $reportId=$positiveId('report_id');
  $snapshot=$positiveId('comparison_snapshot');
  $pickSnapshot=$positiveId('pick_snapshot');
  if($pickGrid->fragment){
   if(!$projectId)throw new InvalidArgumentException('MISSING_PROJECT');
   session_write_close();
   $pages=ComparisonPagePicker::rows($db,$tenant,$projectId,$user,$pickGrid,$pickSnapshot);
   echo ProjectComparisonView::pickerTable($pages,$pickGrid,$projectId,$reportId,$pickSnapshot);
   exit;
  }
  if($grid->fragment){
   if(!$projectId)throw new InvalidArgumentException('MISSING_PROJECT');
   session_write_close();
   $history=ProjectComparisonReportStore::history($db,$tenant,$projectId,$user,$grid,$modes,$snapshot);
   echo ProjectComparisonView::historyTable($history,$grid,$projectId,$reportId,$snapshot);
   exit;
  }
  $projects=ProjectRepository::listForUser($db,$tenant,$user);
  $projectId??=(int)($projects[0]['id']??0);
  if($projectId&&!in_array($projectId,array_map('intval',array_column($projects,'id')),true)){
   $selected=ProjectRepository::activeProject($db,$tenant,$user,$projectId);
   if(!$selected){http_response_code(404);exit;}
   $projects[]=$selected;
  }
  $history=$projectId?ProjectComparisonReportStore::history($db,$tenant,$projectId,$user,$grid,$modes,$snapshot):[];
  if(!$history&&$grid->page>1&&$projectId){
   $grid=ProjectComparisonView::historyGrid(['comparison_page'=>'1']+$_GET,$locale);
   $history=ProjectComparisonReportStore::history($db,$tenant,$projectId,$user,$grid,$modes,$snapshot);
  }
  $pages=$projectId?ComparisonPagePicker::rows($db,$tenant,$projectId,$user,$pickGrid,$pickSnapshot):[];
  if(!$pages&&$pickGrid->page>1&&$projectId){
   $pickGrid=ProjectComparisonView::pickerGrid(['pick_page'=>'1']+$_GET,$locale);
   $pages=ComparisonPagePicker::rows($db,$tenant,$projectId,$user,$pickGrid,$pickSnapshot);
  }
  // A direct filtered link may only match one row even though the project has a valid pair.
  $canCompare=(int)($pages[0]['total']??0)>=2;
  if(!$canCompare&&$pickGrid->search!==''&&$projectId){
   $all=ComparisonPagePicker::rows($db,$tenant,$projectId,$user,ProjectComparisonView::pickerGrid([],$locale),$pickSnapshot);
   $canCompare=count($all)>=2;
   $pickSnapshot??=(int)($all[0]['snapshot']??0);
  }
  $report=null;$previousReport=null;$hasError=($_GET['error']??null)==='1';
  if($reportId&&$projectId>0){
   try{
    $report=ProjectComparisonReportStore::get($db,$tenant,$projectId,$user,$reportId);
    $previousReport=ProjectComparisonReportStore::previous($db,$tenant,$projectId,$user,$reportId);
   }catch(RuntimeException $e){
    if($e->getMessage()!=='COMPARISON_REPORT_NOT_FOUND')throw $e;
    $hasError=true;http_response_code(404);
   }
  }
  $review=null;
  $token=$_GET['review']??null;
  if($reportId===null&&is_string($token)&&preg_match('/^[a-f0-9]{32}$/D',$token)){
   $draft=$_SESSION['comparison_reviews'][$token]??null;
   if($draft&&$draft['scope']===[$tenant,$user,$projectId]&&$draft['expires']>=time()){
    $review=ComparisonPagePicker::review($db,$tenant,$projectId,$user,$draft['checks']);
    unset($_SESSION['comparison_reviews'][$token]);
    $hasError=false;
   }
  }
  if($review===null&&($_GET['error']??null)==='1'&&http_response_code()===200)http_response_code(422);
  echo ProjectComparisonView::render($projects,$pages,Security::csrfToken(),$locale,$projectId,$report,$hasError,$history,$previousReport,$grid,$snapshot,$pickGrid,$pickSnapshot,$canCompare,$review);
 }catch(InvalidArgumentException){http_response_code(400);exit;}
 catch(Throwable $e){
  if(Security::errorCode($e)===403){http_response_code(403);exit;}
  if($fragment){http_response_code(503);exit;}
  if(getenv('AIVISIORY_ENV')==='test')error_log('project comparison GET failure: '.$e->__toString());http_response_code(503);$message=['en'=>'Comparison page temporarily unavailable.','ru'=>'Страница сравнения временно недоступна.','uk'=>'Сторінка порівняння тимчасово недоступна.'][$locale];echo '<!doctype html><html lang="'.$locale.'"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><body class="cabinet-access"><main><header><strong>AIVisiory.com</strong></header><section class="card"><p>'.$message.'</p></section></main></body></html>';}
 exit;
}
header('Content-Type: application/json; charset=utf-8');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
$_POST['lang']=\AIVisiory\Dashboard\DashboardLocalization::locale($_POST['lang']??null);
$redirectPage=static function():void{if(($_POST['response_format']??null)==='page'){$project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;header('Location: /aivisiory/project-seo-comparison?'.http_build_query(['project_id'=>$project,'lang'=>$_POST['lang']??'ru','error'=>1]),true,303);exit;}};
try{
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $target=filter_var($_POST['url_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $check=filter_var($_POST['check_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $mode=$_POST['mode']??null;$others=json_decode((string)($_POST['comparison_ids']??''),true,8,JSON_THROW_ON_ERROR);
 if(!$project||!$target||!$check||!in_array($mode,['keywords','links'],true)||!is_array($others)||!array_is_list($others)||count($others)<1||count($others)>25)throw new InvalidArgumentException('INVALID_SELECTION');
 foreach($others as $id)if(!is_int($id)||$id<1||$id===$target)throw new InvalidArgumentException('INVALID_COMPARISON_ID');
 if(count(array_unique($others))!==count($others))throw new InvalidArgumentException('DUPLICATE_COMPARISON_ID');
 $db=Db::connect();if(!ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$project)||!Security::urlAccess($db,$identity['tenant_id'],$project,$target))throw new RuntimeException('FORBIDDEN');
 $saved=\AIVisiory\Seo\PageCheckHistory::reportById($db,$identity['tenant_id'],$project,$target,$check);
 if($saved===null){$redirectPage();http_response_code(404);echo json_encode(['error'=>'REPORT_NOT_FOUND']);exit;}
 $report=$saved['report'];
 if($mode==='keywords'){
  $keywords=json_decode((string)($_POST['keywords_by_id']??''),true,12,JSON_THROW_ON_ERROR);
  $competitors=json_decode((string)($_POST['competitors']??'[]'),true,12,JSON_THROW_ON_ERROR);
  if(!is_array($keywords)||!is_array($competitors))throw new InvalidArgumentException('INVALID_KEYWORDS');
  $result=\AIVisiory\Seo\ProjectScopedKeywordReport::attach($db,$report,$identity['tenant_id'],$project,$identity['user_id'],$target,$others,$keywords,$competitors);
 }else{
  // Existing API clients may request current links. The cabinet pins every chosen check.
  if(array_key_exists('comparison_checks',$_POST)){
   if(!is_string($_POST['comparison_checks']))throw new InvalidArgumentException('INVALID_CHECK_SELECTION');
   $pinned=[$target=>$check]+ComparisonPagePicker::selectedChecks($others,$_POST['comparison_checks']);
  }
  $graph=\AIVisiory\Seo\ProjectLinkSnapshotRepository::graph($db,$identity['tenant_id'],$project,$identity['user_id'],array_merge([$target],$others));
  ComparisonPagePicker::assertCurrent($db,$identity['tenant_id'],$project,$identity['user_id'],$target,$check,$others,$graph['snapshot_provenance']['check_id_by_url_id']);
  foreach($pinned??[] as $id=>$expected){
   if(($graph['snapshot_provenance']['check_id_by_url_id'][$id]??null)!==$expected)
    throw new DomainException('COMPARISON_PAGES_CHANGED');
  }
  $result=\AIVisiory\Seo\ProjectGraphFactorIntegration::attach($report,$graph);
 }
 $stored=\AIVisiory\Seo\ProjectComparisonReportStore::save($db,$identity['tenant_id'],$project,$identity['user_id'],$target,$check,$mode,array_merge([$target],$others),$result);
 if(($_POST['response_format']??null)==='page'){header('Location: /aivisiory/project-seo-comparison?'.http_build_query(['project_id'=>$project,'lang'=>$_POST['lang'],'report_id'=>$stored['report_id']]),true,303);exit;}
 echo json_encode(['status'=>'LOCAL_PROJECT_COMPARISON','charged'=>false,'persisted'=>true,'report_id'=>$stored['report_id'],'replayed'=>$stored['replayed'],'report'=>$result],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
}catch(InvalidArgumentException|JsonException $e){$redirectPage();http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(DomainException $e){
 if(isset($pinned)&&($_POST['response_format']??null)==='page'&&
    in_array($e->getMessage(),['COMPARISON_PAGES_CHANGED','LINK_SNAPSHOT_NOT_FOUND_OR_FORBIDDEN'],true)){
  // One-use draft per tab. Revalidate membership and resolve URLs from MySQL after the redirect.
  $token=bin2hex(random_bytes(16));
  $reviews=array_filter($_SESSION['comparison_reviews']??[],static fn($r)=>$r['expires']>=time());
  $reviews[$token]=['scope'=>[$identity['tenant_id'],$identity['user_id'],$project],'expires'=>time()+300,'checks'=>$pinned];
  $_SESSION['comparison_reviews']=array_slice($reviews,-5,null,true);
  header('Location: /aivisiory/project-seo-comparison?'.http_build_query([
   'project_id'=>$project,'lang'=>$_POST['lang'],'error'=>1,'review'=>$token]).'#comparison-review',true,303);
  exit;
 }
 $redirectPage();http_response_code(422);echo json_encode(['error'=>'PROJECT_EVIDENCE_UNAVAILABLE']);}
catch(Throwable $e){$redirectPage();$code=Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>$code===403?'FORBIDDEN':($code===401?'UNAUTHENTICATED':'COMPARISON_UNAVAILABLE')]);}
