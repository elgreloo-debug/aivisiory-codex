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
try {$db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);}catch(Throwable $e){SessionGuard::pageFailure($e,$_GET['lang']??'ru');}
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
  $items=\AIVisiory\Ui\ProjectBar::options($db,$identity['tenant_id'],$identity['user_id']);
  $account=CabinetMenu::load($db,$identity['user_id']);
  $selected=(int)($_GET['project_id']??0);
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
          'service_kind','service_number','service_state','service_order','service_from','service_to','service_page','service_blocks','report_blocks'] as $key){
  if(!isset($input[$key])&&isset($input['keep_'.$key]))$input[$key]=$input['keep_'.$key];
 }
 $integer=static function(string $key,int $default)use($input):int {
  if(!isset($input[$key]))return $default;
  $n=filter_var($input[$key],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($n===false)throw new InvalidArgumentException('INVALID_ID');
  return $n;
 };
 $scope=ProjectRepository::dashboardPage($db,$identity['tenant_id'],$identity['user_id'],$integer('project_id',0),$integer('project_page',1),$input);
 if(!$scope)dashboardError(404,$locale,['en'=>'Project unavailable','ru'=>'Проект недоступен','uk'=>'Проєкт недоступний'][$locale]);
 $scope['explicit_project']=$integer('project_id',0);
 $active=$scope['active'];
 $scope['account']=CabinetMenu::load($db,$identity['user_id']);
 $scope['all_options']=\AIVisiory\Ui\ProjectBar::options($db,$identity['tenant_id'],$identity['user_id']);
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
 $scope['report_blocks']=$blocks;
 if(!in_array($sort,['newest','oldest','most_issues','fewest_issues','url','url_desc','score','low_score','passed','progress','done'],true))throw new InvalidArgumentException('INVALID_SORT');
 $result=$active?RecentReports::pageForProject($db,$identity['tenant_id'],$identity['user_id'],$active,$page,20,$reportUrl,$reportStatus,$from,$to,$sort,$blocks):['rows'=>[],'total'=>0,'page'=>1,'pages'=>1];
 if ($active && $scope['explicit_project']) {
  require_once __DIR__.'/../src/Dashboard/ProjectSnapshot.php';
  require_once __DIR__.'/../src/Dashboard/ProjectOverview.php';
  $scope['overview']=\AIVisiory\Dashboard\ProjectOverview::load($db,$identity['tenant_id'],$identity['user_id'],$active,$input['queue']??'all',$integer('queue_page',1));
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
