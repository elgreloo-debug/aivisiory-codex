<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/SessionGuard.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Pagination/SqlPager.php';

use AIVisiory\Infrastructure\Db;
use AIVisiory\Pagination\SqlPager;
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;

Security::headers();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('Vary: Cookie');

if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){
 http_response_code(405);header('Allow: GET');echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;
}

try{
 if(session_status()!==PHP_SESSION_ACTIVE)session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
 SessionGuard::touch();
 $identity=Security::requireIdentity($_SESSION);
 $path=(string)parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH);
 if(!preg_match('~^/aivisiory/api/tables/([a-z0-9_-]+)/?$~D',$path,$matches))throw new InvalidArgumentException('INVALID_DATASET');
 $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000]]);
 $size=filter_var($_GET['size']??20,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
 $sort=$_GET['sort']??'newest';
 $search=$_GET['q']??'';
 if($page===false||$size===false||!is_string($sort)||!is_string($search))throw new InvalidArgumentException('INVALID_PAGING');
 $result=SqlPager::fetch(Db::connect(),$matches[1],$identity['tenant_id'],$identity['user_id'],$page,$size,$sort,$search);
 echo json_encode(['ok'=>true]+$result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
}catch(DomainException $e){
 http_response_code(404);echo json_encode(['error'=>'DATASET_NOT_FOUND']);
}catch(InvalidArgumentException $e){
 http_response_code(400);echo json_encode(['error'=>'INVALID_REQUEST']);
}catch(Throwable $e){
 $status=match($e->getMessage()){'UNAUTHENTICATED','SESSION_EXPIRED'=>401,'FORBIDDEN'=>403,default=>503};
 http_response_code($status);error_log('Table API failed: '.get_class($e));
 echo json_encode(['error'=>match($status){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',default=>'SERVICE_UNAVAILABLE'}]);
}
