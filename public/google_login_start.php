<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/Google/GoogleOAuth.php';require_once __DIR__.'/../src/Google/GoogleSignIn.php';
use AIVisiory\Security\Security;use AIVisiory\Google\GoogleSignIn;
Security::headers();header('Cache-Control: no-store');$secure=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';if(session_status()!==PHP_SESSION_ACTIVE)session_start(Security::sessionOptions($secure));
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
try{Security::requireCsrf($_POST['csrf']??null);$url=GoogleSignIn::begin($_SESSION);header('Location: '.$url,true,303);}catch(Throwable $e){error_log('Google login start: '.get_class($e));http_response_code(503);echo 'Google sign-in unavailable';}
