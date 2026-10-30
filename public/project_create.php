<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Dashboard/ProjectCreator.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Dashboard\ProjectCreator;
Security::headers();header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST');http_response_code(405);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 Security::requireCsrf($_POST['csrf']??null);
 if(!is_string($_POST['hostname']??null))throw new InvalidArgumentException('INVALID_HOST');
 $db=Db::connect();$newProject=ProjectCreator::create($db,$identity['tenant_id'],$identity['user_id'],$_POST['hostname']);
 if(($_POST['return_to']??'')==='analysis-workspace'){require_once __DIR__.'/../src/LocalAnalysis/WorkspaceText.php';$lang=\AIVisiory\LocalAnalysis\WorkspaceText::locale($_POST['lang']??'en');header('Location: /aivisiory/analysis-workspace?'.http_build_query(['project_id'=>$newProject,'lang'=>$lang]),true,303);exit;}
 $_SESSION['project_flash']='Проект создан. Теперь можно добавить URL для анализа.';
 header('Location: /aivisiory/dashboard',true,303);exit;
}catch(InvalidArgumentException $e){http_response_code(422);echo 'Неверный адрес сайта. Укажите домен без пути, например example.com.';}
catch(PDOException $e){error_log('Project create database failure: '.$e->getCode());http_response_code($e->getCode()==='23000'?409:503);echo $e->getCode()==='23000'?'Этот сайт уже добавлен в проект.':'Сервис временно недоступен.';}
catch(Throwable $e){$code=Security::errorCode($e);if($e->getMessage()==='UNAUTHENTICATED'){$code=401;}http_response_code($code===500?403:$code);echo 'Доступ запрещён или запрос отклонён.';}
