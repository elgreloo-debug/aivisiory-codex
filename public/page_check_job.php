<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Seo/SeoJobQueue.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Seo\SeoJobQueue;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET');echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {SessionGuard::touch();$i=Security::requireIdentity($_SESSION);$p=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$id=filter_var($_GET['job_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$p||!$id)throw new InvalidArgumentException();$db=Db::connect();if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$i['tenant_id'],$i['user_id'],$p))throw new RuntimeException('FORBIDDEN');$row=SeoJobQueue::status($db,$i['tenant_id'],$p,$i['user_id'],$id);if(!$row)throw new RuntimeException('NOT_FOUND');echo json_encode(['job'=>$row]);}
catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(Throwable $e){$code=Security::errorCode($e);$status=$code===500?($e->getMessage()==='NOT_FOUND'?404:503):$code;http_response_code($status);echo json_encode(['error'=>match($status){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',404=>'JOB_NOT_FOUND',default=>'JOB_UNAVAILABLE'}]);}
