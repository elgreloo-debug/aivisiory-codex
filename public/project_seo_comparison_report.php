<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Seo/ProjectComparisonReportStore.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Seo\ProjectComparisonReportStore;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 $project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $reportId=filter_var($_GET['report_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project||!$reportId)throw new InvalidArgumentException('INVALID_REPORT_ID');
 $db=Db::connect();$report=ProjectComparisonReportStore::get($db,$identity['tenant_id'],$project,$identity['user_id'],$reportId);
 echo json_encode(['status'=>'STORED_PROJECT_COMPARISON','charged'=>false,'persisted'=>true,'report'=>$report],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
}catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(Throwable $e){$code=Security::errorCode($e);http_response_code($code===500?404:$code);echo json_encode(['error'=>$code===403?'FORBIDDEN':($code===401?'UNAUTHENTICATED':'COMPARISON_REPORT_NOT_FOUND')]);}
