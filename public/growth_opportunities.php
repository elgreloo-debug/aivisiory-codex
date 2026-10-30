<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Google/GoogleOAuth.php';require_once __DIR__.'/../src/Google/GoogleConnections.php';require_once __DIR__.'/../src/Google/GoogleMetrics.php';require_once __DIR__.'/../src/Growth/OpportunityEngine.php';require_once __DIR__.'/../src/Growth/GscOpportunityService.php';require_once __DIR__.'/../src/Growth/ActionPlan.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Growth\GscOpportunityService;
Security::headers();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new \RuntimeException('METHOD_NOT_ALLOWED');
 SessionGuard::touch();$id=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);
 $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $days=filter_var($_POST['days']??28,FILTER_VALIDATE_INT);
 if(!$project||!in_array($days,[7,28,90],true))throw new \RuntimeException('INVALID_REQUEST');
 echo json_encode(GscOpportunityService::fetch(Db::connect(),$id['tenant_id'],$id['user_id'],$project,$days),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(\Throwable $e){error_log('Growth opportunities: '.get_class($e).' '.$e->getMessage());http_response_code(400);echo json_encode(['status'=>'NEEDS_CONNECTION','error'=>'Не удалось получить возможности роста. Проверьте подключение GSC и доступ к проекту.'],JSON_UNESCAPED_UNICODE);}
