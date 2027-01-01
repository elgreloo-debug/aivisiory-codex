<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';require_once __DIR__.'/../src/Dashboard/DashboardView.php';require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';require_once __DIR__.'/../src/Dashboard/RecentReports.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Dashboard\RecentReports;use AIVisiory\Dashboard\ProjectRepository;use AIVisiory\Dashboard\DashboardView;
require_once __DIR__.'/../src/Account/CabinetMenu.php';
use AIVisiory\Account\CabinetMenu;
Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
if(($_SERVER['REQUEST_METHOD']??'')==='GET'&&isset($_SERVER['HTTP_X_DASHBOARD_TAB'])){
 $status=403;
 try{
  $db=SessionGuard::touchAndConnect();
  $role=ProjectRepository::membershipRole($db,$_SESSION['tenant_id'],$_SESSION['user_id']);
  if($role!==null&&isset($_SESSION['dashboard_tabs'][$role])
    &&hash_equals($_SESSION['dashboard_tabs'][$role],$_SERVER['HTTP_X_DASHBOARD_TAB']))$status=204;
 }catch(Throwable $e){$status=Security::errorCode($e)===401?401:503;}
 session_abort();
 http_response_code($status);exit;
}
// Refresh only the signed-in user's service reports for the active project.
if(isset($_GET['service_fragment'])){
 header('Content-Type: application/json; charset=utf-8');
 if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){
  header('Allow: GET');http_response_code(405);echo '{"error":true}';exit;
 }
 try{
  $db=SessionGuard::touchAndConnect();
  $identity=Security::requireIdentity($_SESSION);
  session_write_close();
  $locale=\AIVisiory\Dashboard\DashboardLocalization::locale($_GET['lang']??null);
  $project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($_GET['service_fragment']!=='1'||!$project)throw new InvalidArgumentException('INVALID_ID');
  require_once __DIR__.'/../src/Dashboard/HistoryReturn.php';
  $seo=array_filter(\AIVisiory\Dashboard\HistoryReturn::filters($_GET),static fn($key)=>str_starts_with($key,'report_'),ARRAY_FILTER_USE_KEY);
  $db->beginTransaction();
  Security::lockProjectAccess($db,$identity['tenant_id'],$identity['user_id'],$project,activeOnly:true);
  $list=ProjectRepository::serviceHistory($db,$identity['tenant_id'],$identity['user_id'],$project,$_GET);
  $db->commit();
  echo json_encode(['project'=>(string)$project,'lang'=>$locale,'query'=>$list['query'],
   'html'=>DashboardView::services($list['rows'],$project,$locale,$list,$seo,true)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }catch(Throwable $e){
  if(isset($db)&&$db->inTransaction())$db->rollBack();
  http_response_code($e instanceof InvalidArgumentException?400:Security::errorCode($e));
  echo '{"error":true}';
 }
 exit;
}
// The site-page list has its own small response. Do not load other dashboard panels.
if(isset($_GET['queue_fragment'])){
 header('Content-Type: application/json; charset=utf-8');
 if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){
  header('Allow: GET');http_response_code(405);echo '{"error":true}';exit;
 }
 try{
  $db=SessionGuard::touchAndConnect();
  $identity=Security::requireIdentity($_SESSION);
  session_write_close();
  $locale=\AIVisiory\Dashboard\DashboardLocalization::locale($_GET['lang']??null);
  $project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($_GET['queue_fragment']!=='1'||!$project)throw new InvalidArgumentException('INVALID_ID');
  require_once __DIR__.'/../src/Dashboard/ProjectOverview.php';
  $db->beginTransaction();
  Security::lockProjectAccess($db,$identity['tenant_id'],$identity['user_id'],$project,activeOnly:true);
  $list=\AIVisiory\Dashboard\ProjectOverview::pageList($db,$identity['tenant_id'],$project,$_GET);
  $db->commit();
  echo json_encode(['project'=>(string)$project,'lang'=>$locale,'query'=>$list['query'],
      'html'=>\AIVisiory\Dashboard\ProjectOverview::listContent($list,$project,$locale)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }catch(Throwable $e){
  if(isset($db)&&$db->inTransaction())$db->rollBack();
  http_response_code($e instanceof InvalidArgumentException?400:Security::errorCode($e));
  echo '{"error":true}';
 }
 exit;
}
try {$db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);}catch(Throwable $e){
 // A background menu request must never follow the login redirect or receive login HTML.
 if(($_SERVER['REQUEST_METHOD']??'')==='GET'&&($_GET['project_menu']??null)==='1'){
  http_response_code(Security::errorCode($e)===401?401:503);
  header('Content-Type: application/json; charset=utf-8');
  echo '{"error":true}';
  exit;
 }
 SessionGuard::pageFailure($e,$_GET['lang']??'ru');
}
$locale=\AIVisiory\Dashboard\DashboardLocalization::locale($_GET['lang']??null);
function dashboardError(int $status,string $locale,string $message,int $project=0):never {
 http_response_code($status);
 $url='/aivisiory/dashboard?lang='.$locale.($project?'&amp;project_id='.$project:'');
 $label=['en'=>'Back to dashboard','ru'=>'Вернуться в кабинет','uk'=>'Повернутися до кабінету'][$locale];
 echo '<!doctype html><html lang="'.$locale.'"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$label.'</title><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><body class="cabinet-access"><main><header><strong>AIVisiory.com</strong></header><section class="card"><h1 role="alert">'.$message.'</h1><a href="'.$url.'">'.$label.'</a></section></main></body></html>';
 exit;
}
$active=0;
try {

 $role=ProjectRepository::membershipRole($db,$identity['tenant_id'],$identity['user_id']);
 if($role===null)dashboardError(403,$locale,['en'=>'Access denied','ru'=>'Нет доступа','uk'=>'Немає доступу'][$locale]);
 if(($_SERVER['REQUEST_METHOD']??'')==='GET' && ($_GET['project_menu']??'')==='1'){
  require_once __DIR__.'/../src/Ui/ProjectBar.php';
  $selected=filter_var($_GET['project_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
  if($selected===false)throw new InvalidArgumentException('INVALID_ID');
  if(($_GET['projects_only']??'')==='1'){
   session_write_close();
   header('Content-Type: application/json; charset=utf-8');
   try{
    $batch=\AIVisiory\Ui\ProjectBar::search($db,$identity['tenant_id'],$identity['user_id'],$selected,
     $_GET['project_search']??'',$_GET['search_page']??1);
    echo json_encode($batch,JSON_THROW_ON_ERROR);
   }catch(InvalidArgumentException){
    http_response_code(400);echo '{"error":true}';
   }
   exit;
  }
  $items=\AIVisiory\Ui\ProjectBar::options($db,$identity['tenant_id'],$identity['user_id'],$selected);
  $account=CabinetMenu::load($db,$identity['user_id']);
  if(!in_array($selected,array_map('intval',array_column($items,'id')),true))$selected=0;
  $menu=CabinetMenu::render($account,$locale,$role,Security::csrfToken(),$selected);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode(['projects'=>$items,'menu'=>$menu,'create'=>in_array($role,['owner','admin','member'],true)],JSON_THROW_ON_ERROR);
  exit;
 }
 if(($_SERVER['REQUEST_METHOD']??'')==='GET' && ($_GET['demo']??'')==='overview'){
  require __DIR__.'/../src/Dashboard/DesignDemo.php';
  exit;
 }
 // Each GET form carries only the other panel's filters under distinct names.
 require_once __DIR__.'/../src/Ui/ProjectBar.php';
 $input=['lang'=>$locale]+$_GET;
 foreach(['report_url','report_status','report_sort','report_from','report_to','report_page',
          'service_q','service_kind','service_number','service_state','service_order','service_from','service_to','service_page','service_blocks','report_blocks'] as $key){
  if(!isset($input[$key])&&isset($input['keep_'.$key]))$input[$key]=$input['keep_'.$key];
 }
 $integer=static function(string $key,int $default)use($input):int {
  if(!isset($input[$key]))return $default;
  $n=filter_var($input[$key],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($n===false)throw new InvalidArgumentException('INVALID_ID');
  return $n;
 };
 if(isset($_GET['project_fragment'])){
  if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
  if($_GET['project_fragment']!=='1')throw new InvalidArgumentException('INVALID_FILTER');
  $csrf=Security::csrfToken();
  session_write_close();
  $scope=ProjectRepository::dashboardPage($db,$identity['tenant_id'],$identity['user_id'],0,$integer('project_page',1),$input);
  echo DashboardView::projectFragment($scope,$locale,$role,$csrf);
  exit;
 }
 foreach(['report_url','report_status','report_sort','report_from','report_to'] as $key){
  if(isset($input[$key])&&!is_string($input[$key]))throw new InvalidArgumentException('INVALID_FILTER');
 }
 $reportUrl=trim($input['report_url']??'');
 $reportStatus=$input['report_status']??'all';
 $from=$input['report_from']??'';
 $to=$input['report_to']??'';
 $sort=$input['report_sort']??'newest';
 $page=$integer('report_page',1);
 $blocks=$integer('report_blocks',1);
 if($blocks>5)throw new InvalidArgumentException('INVALID_FILTER');
 if(!in_array($sort,['newest','oldest','most_issues','fewest_issues','url','url_desc','score','low_score','passed','fewest_passed','progress','least_progress','done','least_done'],true))throw new InvalidArgumentException('INVALID_SORT');
 if(isset($_GET['report_fragment'])){
  if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
  $active=$integer('project_id',0);
  if(!$active||$blocks!==1||$_GET['report_fragment']!=='1')throw new InvalidArgumentException('INVALID_FILTER');
  session_write_close();
  if(!ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$active)){http_response_code(404);exit;}
  require_once __DIR__.'/../src/Dashboard/HistoryReturn.php';
  $keep=array_filter(\AIVisiory\Dashboard\HistoryReturn::filters($input),static fn($key)=>str_starts_with($key,'service_'),ARRAY_FILTER_USE_KEY);
  $batch=RecentReports::pageForProject($db,$identity['tenant_id'],$identity['user_id'],$active,$page,20,$reportUrl,$reportStatus,$from,$to,$sort);
  echo RecentReports::render($batch['rows'],$active,$locale,$reportUrl,$reportStatus,$batch['total'],$batch['page'],$batch['pages'],$from,$to,$sort,$keep);
  exit;
 }
 $scope=ProjectRepository::dashboardPage($db,$identity['tenant_id'],$identity['user_id'],$integer('project_id',0),$integer('project_page',1),$input);
 if(!$scope)dashboardError(404,$locale,['en'=>'Project unavailable','ru'=>'Проект недоступен','uk'=>'Проєкт недоступний'][$locale]);
 $scope['explicit_project']=$integer('project_id',0);
 $active=$scope['active'];
 $scope['account']=CabinetMenu::load($db,$identity['user_id']);
 $scope['all_options']=\AIVisiory\Ui\ProjectBar::options($db,$identity['tenant_id'],$identity['user_id'],$active);
 $scope['report_blocks']=$blocks;
 $result=$active?RecentReports::pageForProject($db,$identity['tenant_id'],$identity['user_id'],$active,$page,20,$reportUrl,$reportStatus,$from,$to,$sort,$blocks):['rows'=>[],'total'=>0,'page'=>1,'pages'=>1];
 if ($active && $scope['explicit_project']) {
  require_once __DIR__.'/../src/Dashboard/ProjectSnapshot.php';
  require_once __DIR__.'/../src/Dashboard/ProjectOverview.php';
  $scope['overview']=\AIVisiory\Dashboard\ProjectOverview::load($db,$identity['tenant_id'],$identity['user_id'],$active,$input['queue']??'all',$integer('queue_page',1),$input);
  $scope['snapshot']=\AIVisiory\Dashboard\ProjectSnapshot::load($db,$identity['tenant_id'],$identity['user_id'],$active);
  require_once __DIR__.'/../src/Seo/ProjectPlan.php';
  require_once __DIR__.'/../src/Dashboard/DailyTask.php';
  $scope['due_task']=\AIVisiory\Dashboard\DailyTask::find($db,$identity['tenant_id'],$active,$identity['user_id']);
  $plan=new \AIVisiory\Seo\ProjectPlan($db,$identity['tenant_id'],$active,$identity['user_id']);
  $scope['latest']=$plan->read('open','','priority',1,1,true)['counts'];
  if (\AIVisiory\Google\ProjectReports::client()) {
   $scope['sources']=array_keys(\AIVisiory\Google\ProjectReports::choices($db,$identity['tenant_id'],$active,$identity['user_id']));
  }
 }
 if ($active && \AIVisiory\Google\ProjectReports::client()) {
  require_once __DIR__.'/../src/Google/TrendHistory.php';
  $scope['traffic_alerts']=\AIVisiory\Google\TrendHistory::alerts($db,$identity['tenant_id'],$active,$identity['user_id']);
 }
 echo DashboardView::render($scope['rows'],'',$role,Security::csrfToken(),$locale,$active,$result['rows'],$reportUrl,$reportStatus,$result['total'],$result['page'],$result['pages'],$from,$to,$sort,$scope);
}catch(InvalidArgumentException $e){
 $message=match($e->getMessage()){
  'INVALID_DATE','INVALID_DATE_RANGE'=>['en'=>'Check the dates. The start date must not follow the end date.','ru'=>'Проверьте даты. Начало периода не может быть позже его окончания.','uk'=>'Перевірте дати. Початок періоду не може бути пізніше за його кінець.'],
  default=>['en'=>'Check the project and report filters.','ru'=>'Проверьте проект и фильтры отчётов.','uk'=>'Перевірте проєкт і фільтри звітів.']
 };
 dashboardError(400,$locale,$message[$locale],$active);
}catch(Throwable $e){
 error_log('Dashboard failed: '.get_class($e));
 dashboardError(503,$locale,['en'=>'Dashboard temporarily unavailable.','ru'=>'Личный кабинет временно недоступен.','uk'=>'Особистий кабінет тимчасово недоступний.'][$locale]);
}
