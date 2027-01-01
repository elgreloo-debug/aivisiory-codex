<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Ui/Grid.php';
use AIVisiory\Ui\Grid;

require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectLifecycle.php';require_once __DIR__.'/../src/Dashboard/ProjectHistoryView.php';
use AIVisiory\Security\{Security,SessionGuard};use AIVisiory\Dashboard\{ProjectLifecycle,ProjectArchiveView,ProjectHistoryView};
$lang=ProjectArchiveView::locale($_GET['lang']??null);$words=ProjectArchiveView::words($lang);Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{
 $db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);$project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$cursor=filter_var($_GET['before_id']??PHP_INT_MAX,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if($project===false||$cursor===false)throw new InvalidArgumentException('INVALID_SCOPE');
 session_write_close();
 $labels=ProjectHistoryView::words($lang);
 $columns=[];foreach(['at','action','actor','before','after'] as $key)$columns[$key]=$labels[$key];
 $actions=array_intersect_key($labels,array_flip(['ARCHIVED','RESTORED']));
 $grid=Grid::live($_GET,$lang,20,$columns);
 $events=ProjectLifecycle::events($db,$identity['tenant_id'],$identity['user_id'],$project,20,$cursor,$grid,$actions);
 if(!$events&&$grid->page>1&&!$grid->fragment){
  $grid=Grid::live(['grid_page'=>'1']+$_GET,$lang,20,$columns);
  $events=ProjectLifecycle::events($db,$identity['tenant_id'],$identity['user_id'],$project,20,$cursor,$grid,$actions);
 }
 echo ProjectHistoryView::render($events,$project,$lang,false,'',$grid,$cursor);
}catch(InvalidArgumentException){http_response_code(422);echo $words['invalid'];}catch(Throwable $e){http_response_code(Security::errorCode($e));echo $words['denied'];}
