<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/ProjectReports.php';
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Dashboard/ProjectCreator.php';
require_once __DIR__.'/../src/Dashboard/DashboardLocalization.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Dashboard\ProjectCreator;
use AIVisiory\Dashboard\DashboardLocalization;
Security::headers();header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST');http_response_code(405);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$lang=DashboardLocalization::locale($_POST['lang']??$_SESSION['locale']??null);
$t=match($lang){
 'en'=>['invalid'=>'Enter a website domain without a path, for example example.com.','duplicate'=>'This website is already in your projects.','unavailable'=>'Project creation is temporarily unavailable.','denied'=>'Access denied or request rejected.','created'=>'Project created. You can now add URLs to analyze.'],
 'uk'=>['invalid'=>'Укажіть домен сайту без шляху, наприклад example.com.','duplicate'=>'Цей сайт уже є у ваших проєктах.','unavailable'=>'Створення проєкту тимчасово недоступне.','denied'=>'Доступ заборонено або запит відхилено.','created'=>'Проєкт створено. Тепер можна додати URL для аналізу.'],
 default=>['invalid'=>'Неверный адрес сайта. Укажите домен без пути, например example.com.','duplicate'=>'Этот сайт уже добавлен в проект.','unavailable'=>'Сервис временно недоступен.','denied'=>'Доступ запрещён или запрос отклонён.','created'=>'Проект создан. Теперь можно добавить URL для анализа.'],
};
header('Content-Type: text/html; charset=UTF-8');
try {
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 Security::requireCsrf($_POST['csrf']??null);
 if(array_key_exists('public_url',$_POST)){
  $t['invalid']=match($lang){
   'en'=>'Enter a public HTTPS page URL without credentials, parameters or a fragment.',
   'uk'=>'Вкажіть публічну HTTPS-адресу сторінки без даних входу, параметрів і фрагмента.',
   default=>'Укажите публичный HTTPS-адрес страницы без данных входа, параметров и фрагмента.'
  };
  if(!is_string($_POST['public_url'])||isset($_POST['hostname'])||isset($_POST['connect_google']))throw new InvalidArgumentException('INVALID_URL');
  $target=ProjectCreator::publicPage(Db::connect(),$identity['tenant_id'],$identity['user_id'],$_POST['public_url']);
  header('Location: /aivisiory/analysis-workspace?'.http_build_query($target+['lang'=>$lang,'focus_service'=>'page_seo']).'#check-page',true,303);
  exit;
 }
 if(!is_string($_POST['hostname']??null))throw new InvalidArgumentException('INVALID_HOST');
 $db=Db::connect();$newProject=ProjectCreator::create($db,$identity['tenant_id'],$identity['user_id'],$_POST['hostname']);
 $destination=['project_id'=>$newProject,'lang'=>$lang];
 if(($_POST['connect_google']??null)==='1' && \AIVisiory\Google\ProjectReports::client()) $destination['google']=1;
 header('Location: /aivisiory/analysis-workspace?'.http_build_query($destination),true,303);
 exit;
}catch(InvalidArgumentException $e){http_response_code(422);echo $t['invalid'];}
catch(PDOException $e){error_log('Project create database failure: '.$e->getCode());http_response_code($e->getCode()==='23000'?409:503);echo $e->getCode()==='23000'?$t['duplicate']:$t['unavailable'];}
catch(Throwable $e){$code=Security::errorCode($e);if($e->getMessage()==='UNAUTHENTICATED'){$code=401;}http_response_code($code===500?403:$code);echo $t['denied'];}
