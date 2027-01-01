<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Ui/Grid.php';
use AIVisiory\Ui\Grid;

require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';require_once __DIR__.'/../src/Dashboard/ProjectArchiveView.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Dashboard\ProjectRepository;use AIVisiory\Dashboard\ProjectArchiveView;
Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$locale=ProjectArchiveView::locale($_GET['lang']??$_SESSION['locale']??'en');
try{$db=SessionGuard::touchAndConnect();$i=Security::requireIdentity($_SESSION);$d=ProjectArchiveView::words($locale);
 $csrf=Security::csrfToken();
 session_write_close();
 $columns=['date'=>$d['at'],'host'=>$d['site']];
 $grid=Grid::live($_GET,$locale,50,$columns);
 $rows=ProjectRepository::listArchivedForManager($db,$i['tenant_id'],$i['user_id'],50,$grid);
 if(!$rows&&$grid->page>1&&!$grid->fragment){
  $grid=Grid::live(['grid_page'=>'1']+$_GET,$locale,50,$columns);
  $rows=ProjectRepository::listArchivedForManager($db,$i['tenant_id'],$i['user_id'],50,$grid);
 }
 echo ProjectArchiveView::render($rows,$csrf,$locale,'',$grid);
}catch(InvalidArgumentException){http_response_code(422);echo ProjectArchiveView::words($locale)['invalid'];}
catch(Throwable $e){http_response_code(Security::errorCode($e)===500?403:Security::errorCode($e));exit(ProjectArchiveView::words($locale)['denied']);}
