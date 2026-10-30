<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/AI/OfflineDemoInput.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\AI\OfflineDemoInput;
Security::headers();header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new \RuntimeException('METHOD_NOT_ALLOWED');
 SessionGuard::touch();Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);
 // Reject provenance, pricing, fixture and other client-controlled execution fields.
 $allowed=['csrf','service_id','observation','objective','language'];
 foreach(array_keys($_POST) as $key)if(!in_array($key,$allowed,true))throw new \InvalidArgumentException('Unsupported field');
 echo json_encode(OfflineDemoInput::build($_POST),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
}catch(\Throwable $e){error_log('Offline AI demo: '.get_class($e));http_response_code(400);echo json_encode(['status'=>'INVALID_REQUEST','error'=>'Unable to prepare offline AI demo.'],JSON_THROW_ON_ERROR);}
