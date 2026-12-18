<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Google/GoogleOAuth.php';require_once __DIR__.'/../src/Google/GoogleConnections.php';require_once __DIR__.'/../src/Google/GoogleMetrics.php';require_once __DIR__.'/../src/Growth/ImpactReview.php';require_once __DIR__.'/../src/Growth/LiveImpactService.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Growth\LiveImpactService;
Security::headers();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new \RuntimeException('METHOD_NOT_ALLOWED');
 $db=SessionGuard::touchAndConnect();$id=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);session_write_close();
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $action=filter_var($_POST['action_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $days=filter_var($_POST['days']??28,FILTER_VALIDATE_INT);
 $start=$_POST['after_start']??null;
 if(!$project||!$action||!is_string($start)||!in_array($days,[7,14,28],true))throw new \InvalidArgumentException('INVALID_REQUEST');
 echo json_encode(LiveImpactService::fetch($db,$id['tenant_id'],$id['user_id'],$project,$action,$start,$days),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(\Throwable $e){
 require_once __DIR__.'/../src/Growth/HttpError.php';
 \AIVisiory\Growth\HttpError::respond($e);
}
