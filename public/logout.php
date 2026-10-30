<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/Auth.php';
use AIVisiory\Security\Security;use AIVisiory\Auth\Auth;
Security::headers();header('Cache-Control: no-store');if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit;}session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));try{Security::requireCsrf($_POST['csrf']??null);Auth::logout();header('Location: /aivisiory/login',true,303);}catch(Throwable $e){http_response_code(403);echo 'Forbidden';}
