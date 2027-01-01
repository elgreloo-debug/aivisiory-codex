<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Http/HttpWallDeadline.php';\AIVisiory\Http\HttpWallDeadline::beginForRequest();
require_once __DIR__.'/../../src/Security.php';require_once __DIR__.'/../../src/SessionGuard.php';require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/LocalAnalysis/LocalReportStore.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\LocalAnalysis\LocalReportStore;
Security::headers();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET');echo '{"error":"METHOD_NOT_ALLOWED"}';exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 SessionGuard::touch();$id=Security::requireIdentity($_SESSION);$project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);$q=$_GET['q']??'';$sort=$_GET['sort']??'newest';
 if(!$project||!$page||!is_string($q)||!is_string($sort))throw new InvalidArgumentException('INVALID_INPUT');
 session_write_close();
 echo json_encode(LocalReportStore::page(Db::connect(),$id['tenant_id'],$id['user_id'],$project,'urls',$page,$q,'all',$sort),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(InvalidArgumentException $e){http_response_code(422);echo '{"error":"INVALID_REQUEST"}';}
catch(Throwable $e){$code=Security::errorCode($e);http_response_code($code===500?503:$code);echo json_encode(['error'=>$code===401?'UNAUTHENTICATED':($code===403?'FORBIDDEN':'SERVICE_UNAVAILABLE')]);}
