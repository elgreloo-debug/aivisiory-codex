<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectLifecycle.php';
require_once __DIR__.'/../src/Dashboard/ProjectArchiveView.php';
use AIVisiory\Dashboard\ProjectArchiveView;
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Dashboard\ProjectLifecycle;
Security::headers();header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');http_response_code(405);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$locale=ProjectArchiveView::locale($_POST['lang']??$_SESSION['locale']??null);
$words=ProjectArchiveView::words($locale);
try{
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($project===false)throw new InvalidArgumentException('INVALID_PROJECT');
 ProjectLifecycle::archive(Db::connect(),$identity['tenant_id'],$identity['user_id'],(int)$project);
 $_SESSION['project_flash']=$words['archived'];header('Location: /aivisiory/dashboard?lang='.$locale,true,303);
}catch(InvalidArgumentException){http_response_code(422);echo $words['invalid'];}
catch(Throwable $e){$code=Security::errorCode($e);http_response_code($code===500?403:$code);echo $words['archive_error'];}
