<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Seo/SeoJobQueue.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Seo\SeoJobQueue;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET');echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {SessionGuard::touch();$i=Security::requireIdentity($_SESSION);$p=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$p)throw new InvalidArgumentException('INVALID_PROJECT');$db=Db::connect();if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$i['tenant_id'],$i['user_id'],$p))throw new RuntimeException('FORBIDDEN');echo json_encode(['summary'=>SeoJobQueue::summary($db,$i['tenant_id'],$p,$i['user_id'])]);}
catch(InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(Throwable $e){$code=Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>match($code){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',default=>'QUEUE_UNAVAILABLE'}]);}
