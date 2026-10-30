<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Platform/PlatformAuth.php';
require_once __DIR__.'/../../src/Platform/AdminLocale.php';
require_once __DIR__.'/../../src/Navigation/Breadcrumbs.php';

use AIVisiory\Infrastructure\Db;
use AIVisiory\Navigation\Breadcrumbs;
use AIVisiory\Platform\AdminLocale;
use AIVisiory\Platform\PlatformAuth;
use AIVisiory\Security\Security;

Security::headers();
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
$secure=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';
session_name('AIVISIORY_PLATFORM');
session_start(Security::sessionOptions($secure));
$lang=AdminLocale::resolve($_GET['lang']??$_POST['lang']??'ru');
$t=AdminLocale::copy('login',$lang);
$error=false;
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
 try{
  Security::requireCsrf($_POST['csrf']??null);
  $identity=PlatformAuth::login(Db::connect(),(string)($_POST['email']??''),(string)($_POST['password']??''),(string)($_POST['totp']??''));
  session_regenerate_id(true);$_SESSION=[];$_SESSION['platform_admin_id']=$identity['id'];$_SESSION['platform_role']=$identity['role'];$_SESSION['platform_2fa']=true;$_SESSION['platform_authenticated_at']=time();$_SESSION['csrf']=bin2hex(random_bytes(32));
  header('Location: /aivisiory/admin?lang='.rawurlencode($lang),true,303);exit;
 }catch(Throwable $e){error_log('Platform login denied: '.get_class($e));$error=true;}
}elseif(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET, POST');exit;}
$e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$csrf=Security::csrfToken();$crumbs=Breadcrumbs::render([Breadcrumbs::home(),['label'=>$t['crumb']]]);
?><!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory Platform — <?=$e($t['crumb'])?></title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="stylesheet" href="/aivisiory/assets/css/page-platform-admin-login.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"></head><body><main class="shell"><?=$crumbs?><nav class="locale-switch" aria-label="<?=$e($t['switch'])?>"><a href="?lang=en" lang="en">EN</a> · <a href="?lang=ru" lang="ru">RU</a> · <a href="?lang=uk" lang="uk">UA</a></nav><h1>AIVisiory Platform</h1><p><?=$e($t['caption'])?></p><?php if($error):?><p class="error" role="alert"><?=$e($t['error'])?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="lang" value="<?=$e($lang)?>"><label><?=$e($t['email'])?><input name="email" type="email" autocomplete="username" required maxlength="254"></label><label><?=$e($t['password'])?><input name="password" type="password" autocomplete="current-password" required></label><label><?=$e($t['totp'])?><input name="totp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></label><button type="submit"><?=$e($t['submit'])?></button></form></main></body></html>
