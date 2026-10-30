<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ImpactEndpoint.php';require_once __DIR__.'/../../src/SessionGuard.php';
use AIVisiory\Security\Security;
use AIVisiory\Http\ImpactEndpoint;
Security::headers();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);header('Allow: GET');echo json_encode(['error'=>'METHOD_NOT_ALLOWED']);exit;}
if(session_status()!==PHP_SESSION_ACTIVE){session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));}
try{
 \AIVisiory\Security\SessionGuard::touch();
 // Fail closed before reading configuration or opening a database connection.
 Security::requireIdentity($_SESSION);
 $dsn=getenv('AIVISIORY_DSN');$username=getenv('AIVISIORY_DB_USER');$password=getenv('AIVISIORY_DB_PASSWORD');
 if(!$dsn)throw new RuntimeException('CONFIGURATION_REQUIRED');
 $db=new PDO($dsn,$username?:'', $password?:'', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 $data=ImpactEndpoint::handle($db,$_SESSION,$_GET);echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
}catch(Throwable $e){
 $code=match($e->getMessage()){'UNAUTHENTICATED'=>401,'SESSION_EXPIRED'=>401,'FORBIDDEN'=>403,'INVALID_ID'=>400,'Invalid metric'=>400,default=>500};
 if($e instanceof InvalidArgumentException)$code=400;
 http_response_code($code);error_log('AIVisiory impact endpoint error: '.get_class($e));echo json_encode(['error'=>match($code){401=>'UNAUTHENTICATED',403=>'FORBIDDEN',400=>'INVALID_REQUEST',default=>'INTERNAL_ERROR'}]);
}
