<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';require_once __DIR__.'/../../src/Platform/AdminLocale.php';use AIVisiory\Security\Security;use AIVisiory\Platform\AdminLocale;
Security::headers();header('Cache-Control: no-store');session_name('AIVISIORY_PLATFORM');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit;}
$lang=AdminLocale::resolve($_POST['lang']??'ru');
try{Security::requireCsrf($_POST['csrf']??null);}catch(Throwable $e){http_response_code(403);exit;}
$_SESSION=[];session_regenerate_id(true);header('Location: /aivisiory/admin/login?lang='.rawurlencode($lang),true,303);
