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
 $db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);
 Security::requireCsrf($_POST['csrf']??null);
 $verified=true;
 if(array_key_exists('public_url',$_POST)){
  $t['invalid']=match($lang){
   'en'=>'Enter a public HTTPS page URL without credentials, parameters or a fragment.',
   'uk'=>'Вкажіть публічну HTTPS-адресу сторінки без даних входу, параметрів і фрагмента.',
   default=>'Укажите публичный HTTPS-адрес страницы без данных входа, параметров и фрагмента.'
  };
  if(!is_string($_POST['public_url'])||isset($_POST['hostname'])||isset($_POST['connect_google']))throw new InvalidArgumentException('INVALID_URL');
  $target=ProjectCreator::publicPage($db,$identity['tenant_id'],$identity['user_id'],$_POST['public_url']);
  header('Location: /aivisiory/analysis-workspace?'.http_build_query($target+['lang'=>$lang,'focus_service'=>'page_seo']).'#check-page',true,303);
  exit;
 }
 if(!is_string($_POST['hostname']??null))throw new InvalidArgumentException('INVALID_HOST');
 $newProject=ProjectCreator::create($db,$identity['tenant_id'],$identity['user_id'],$_POST['hostname']);
 $destination=['project_id'=>$newProject,'lang'=>$lang];
 if(($_POST['connect_google']??null)==='1' && \AIVisiory\Google\ProjectReports::client()) $destination['google']=1;
 header('Location: /aivisiory/analysis-workspace?'.http_build_query($destination),true,303);
 exit;
}catch(InvalidArgumentException $e){
 http_response_code(422);
 $message=$t['invalid'];
}catch(PDOException $e){
 $message=$t['unavailable'];
 http_response_code(503);
 if(($e->errorInfo[1]??null)===1062 && isset($db) && !array_key_exists('public_url',$_POST)){
  try {
   $existing=ProjectCreator::accessibleDomain($db,$identity['tenant_id'],$identity['user_id'],$_POST['hostname']);
   http_response_code(409);
   $message=$existing?$t['duplicate']:match($lang){
    'en'=>'This domain cannot be added. Check the spelling or enter another domain.',
    'uk'=>'Цей домен не можна додати. Перевірте написання або введіть інший домен.',
    default=>'Этот домен нельзя добавить. Проверьте написание или введите другой домен.'
   };
  }catch(PDOException $lookup){error_log('Domain lookup failed: '.$lookup->getCode());}
 }else{error_log('Project create database failure: '.$e->getCode());}
}catch(Throwable $e){
 $code=Security::errorCode($e);
 http_response_code($e->getMessage()==='UNAUTHENTICATED'?401:($code===500?403:$code));
 echo $t['denied'];
 exit;
}
if(empty($verified) || array_key_exists('public_url',$_POST)){echo $message;exit;}

// Only redisplay a validated host. Never reflect credentials, paths or URL parameters.
$host='';
$raw=$_POST['hostname']??null;
if(is_string($raw) && strlen($raw)<=2048 && preg_match('~\A(?:https?://)?([a-z0-9.-]+)(?:/|\z)~i',trim($raw),$match)){
 try {$host=ProjectCreator::normalizeHost($match[1]);}catch(InvalidArgumentException){}
}
[$title,$domain,$create,$open,$back]=match($lang){
 'en'=>['Add project','Website domain','Create project','Open project','Dashboard'],
 'uk'=>['Додати проєкт','Домен сайту','Створити проєкт','Відкрити проєкт','Панель керування'],
 default=>['Добавить проект','Домен сайта','Создать проект','Открыть проект','Панель управления']
};
$dashboard='/aivisiory/dashboard?lang='.$lang;
?>
<!doctype html>
<html lang="<?=$lang?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?> — AIVisiory</title>
<link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css">
<link rel="stylesheet" href="/aivisiory/assets/css/vision.css">
</head><body>
<header class="top"><a class="brand" href="<?=$dashboard?>">AIVisiory<span>.com</span></a><a href="<?=$dashboard?>"><?=$back?></a></header>
<main class="shell">
<section class="panel intro">
<h1><?=$title?></h1>
<p id="notice"><?=$message?></p>
<?php if(!empty($existing)): ?>
<p><a id="open-project" href="<?=$dashboard?>&amp;project_id=<?=$existing?>"><?=$open?></a></p>
<?php endif; ?>
<form class="create-project" method="post" action="/aivisiory/project-create">
<input type="hidden" name="lang" value="<?=$lang?>">
<input type="hidden" name="csrf" value="<?=Security::csrfToken()?>">
<label for="hostname"><?=$domain?></label>
<input id="hostname" name="hostname" aria-describedby="notice" maxlength="253" placeholder="example.com" value="<?=htmlspecialchars($host,ENT_QUOTES,'UTF-8')?>" autocomplete="url" required>
<button type="submit"><?=$create?></button>
<?=\AIVisiory\Google\ProjectReports::createButton($lang)?>
</form>
</section></main></body></html>
