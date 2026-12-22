<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Ui/Grid.php';
use AIVisiory\Ui\Grid;

require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';require_once __DIR__.'/../src/Dashboard/ProjectArchiveView.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Dashboard\ProjectRepository;use AIVisiory\Dashboard\ProjectArchiveView;
Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$locale=ProjectArchiveView::locale($_GET['lang']??$_SESSION['locale']??'en');
try{SessionGuard::touch();$i=Security::requireIdentity($_SESSION);$db=Db::connect();$d=ProjectArchiveView::words($locale);
 $grid=new Grid($_GET,$locale,50,['date'=>$d['at'],'host'=>$d['site']]);
 $rows=ProjectRepository::listArchivedForManager($db,$i['tenant_id'],$i['user_id'],50,$grid);
 $total=(int)($rows[0]['total']??0);
 $csrf=Security::csrfToken();}catch(Throwable $e){http_response_code(Security::errorCode($e)===500?403:Security::errorCode($e));exit(ProjectArchiveView::words($locale)['denied']);}
echo ProjectArchiveView::render($rows,$csrf,$locale,$grid->controls(['lang'=>$locale],$total));
