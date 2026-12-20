<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Seo/PageCheckHistory.php';
require_once __DIR__.'/../src/Seo/PageCheckDiff.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Seo\PageCheckHistory;
use AIVisiory\Seo\PageCheckDiff;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET');echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 $project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $urlId=filter_var($_GET['url_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$project||!$urlId)throw new \InvalidArgumentException('INVALID_SELECTION');
 $db=Db::connect();
 if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$project)||!Security::urlAccess($db,$identity['tenant_id'],$project,$urlId))throw new \RuntimeException('FORBIDDEN');
 $pair=PageCheckHistory::latestPair($db,$identity['tenant_id'],$project,$urlId);
 if(!$pair){echo json_encode(['status'=>'INSUFFICIENT_HISTORY','comparison'=>null]);exit;}
 $diff=PageCheckDiff::compare($pair[0]['report'],$pair[1]['report']);
 echo json_encode(['status'=>'OK','older'=>['id'=>$pair[0]['id'],'checked_at'=>$pair[0]['checked_at']],'newer'=>['id'=>$pair[1]['id'],'checked_at'=>$pair[1]['checked_at']],'comparison'=>$diff],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}catch(\InvalidArgumentException $e){http_response_code(422);echo json_encode(['error'=>'INVALID_REQUEST']);}
catch(\Throwable $e){error_log('SEO diff unavailable: '.get_class($e));$code=Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>match($code){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',default=>'COMPARISON_UNAVAILABLE'}]);}
