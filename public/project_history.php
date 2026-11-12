<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectLifecycle.php';require_once __DIR__.'/../src/Dashboard/ProjectHistoryView.php';
use AIVisiory\Security\{Security,SessionGuard};use AIVisiory\Infrastructure\Db;use AIVisiory\Dashboard\{ProjectLifecycle,ProjectArchiveView,ProjectHistoryView};
$lang=ProjectArchiveView::locale($_GET['lang']??null);$words=ProjectArchiveView::words($lang);Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);$project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$cursor=filter_var($_GET['before_id']??PHP_INT_MAX,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if($project===false||$cursor===false)throw new InvalidArgumentException('INVALID_SCOPE');
 $events=ProjectLifecycle::events(Db::connect(),$identity['tenant_id'],$identity['user_id'],$project,21,$cursor);$hasMore=count($events)>20;
 echo ProjectHistoryView::render(array_slice($events,0,20),$project,$lang,$hasMore);
}catch(InvalidArgumentException){http_response_code(422);echo $words['invalid'];}catch(Throwable $e){http_response_code(Security::errorCode($e));echo $words['denied'];}
