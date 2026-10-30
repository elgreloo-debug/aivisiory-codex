<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectLifecycle.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Dashboard\ProjectLifecycle;
Security::headers();header('Cache-Control: no-store');if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');http_response_code(405);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{SessionGuard::touch();$i=Security::requireIdentity($_SESSION);Security::requireCsrf($_POST['csrf']??null);$p=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($p===false)throw new InvalidArgumentException('INVALID_PROJECT');ProjectLifecycle::restore(Db::connect(),$i['tenant_id'],$i['user_id'],(int)$p);$_SESSION['project_flash']='Project restored.';header('Location: /aivisiory/dashboard',true,303);}catch(InvalidArgumentException){http_response_code(422);echo 'Invalid project.';}catch(Throwable $e){$code=Security::errorCode($e);http_response_code($code===500?403:$code);echo 'Project restore was rejected.';}
