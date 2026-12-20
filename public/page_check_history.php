<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Seo/PageCheckHistory.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Seo\PageCheckHistory;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 $project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $urlId=filter_var($_GET['url_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project||!$urlId)throw new \InvalidArgumentException('INVALID_SELECTION');
 $db=Db::connect();if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$project)||!Security::urlAccess($db,$identity['tenant_id'],$project,$urlId))throw new \RuntimeException('FORBIDDEN');
 $checkId=filter_var($_GET['check_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(isset($_GET['check_id'])&&!$checkId)throw new \InvalidArgumentException('INVALID_CHECK_ID');
 if($checkId){
  $saved=PageCheckHistory::reportById($db,$identity['tenant_id'],$project,$urlId,$checkId);
  if($saved===null){http_response_code(404);echo json_encode(['error'=>'REPORT_NOT_FOUND']);exit;}
  echo json_encode($saved,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
 }else echo json_encode(['history'=>PageCheckHistory::recent($db,$identity['tenant_id'],$project,$urlId)],JSON_UNESCAPED_UNICODE);
}catch(\InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(\Throwable $e){$code=Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>$code===500?'HISTORY_UNAVAILABLE':($code===401?'UNAUTHENTICATED':($code===403?'FORBIDDEN':'REQUEST_FAILED'))]);}
