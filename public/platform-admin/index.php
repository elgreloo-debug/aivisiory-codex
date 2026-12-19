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
session_name('AIVISIORY_PLATFORM');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
if(($_SERVER['REQUEST_METHOD']??'')==='GET'&&isset($_SERVER['HTTP_X_PLATFORM_TAB'])){
 // A stale page must never invalidate a different current operator's session.
 if(!isset($_SESSION['platform_tab'])||!hash_equals($_SESSION['platform_tab'],$_SERVER['HTTP_X_PLATFORM_TAB'])){
  http_response_code(403);exit;
 }
 try{
  $current=PlatformAuth::requireSession($_SESSION);
  $connection=Db::connect();
  $query=$connection->prepare('SELECT role,enabled FROM platform_administrators WHERE id=?');
  $query->execute([$current['id']]);
  $record=$query->fetch(PDO::FETCH_ASSOC);
  if(!$record||!(bool)$record['enabled']||$record['role']!==$current['role']){
   $_SESSION=[];
   if($record){
    $event=(bool)$record["enabled"]?"SESSION_ROLE_CHANGED":"SESSION_DISABLED";
    $connection->prepare("INSERT INTO platform_admin_audit(admin_id,event) VALUES(?,?)")->execute([$current["id"],$event]);
   }
   http_response_code(403);exit;
  }
  if($record['role']==='operator'&&isset($_SERVER['HTTP_X_PROJECT_REVISION'])){
   require_once __DIR__.'/../../src/Platform/OperatorProjects.php';
   if(\AIVisiory\Platform\OperatorProjects::version($connection,$current['id'])!==$_SERVER['HTTP_X_PROJECT_REVISION']){
    http_response_code(409);exit;
   }
  }
  http_response_code(204);
 }catch(Throwable $e){http_response_code($e->getMessage()==='PLATFORM_UNAUTHENTICATED'?401:503);}
 exit;
}
$lang=AdminLocale::resolve($_GET['lang']??'ru');
$t=AdminLocale::copy('overview',$lang);
try{
 $identity=PlatformAuth::requireSession($_SESSION);
 $db=Db::connect();$q=$db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=?');
 $q->execute([$identity['id']]);$admin=$q->fetch(PDO::FETCH_ASSOC);
 if(!$admin||!(bool)$admin['enabled']||$admin['role']!==$identity['role'])throw new RuntimeException('ACCESS_REVOKED');
}catch(Throwable $e){header('Location: /aivisiory/admin/login?lang='.rawurlencode($lang),true,303);exit;}

$role=(string)$identity['role'];
$roleLabel=$t[$role]??$role;
$isOwner=$role==='owner';
$access=[
 'readiness'=>['owner','operator','auditor'],'users'=>['owner'],'projects'=>['owner','operator','auditor'],
 'services'=>['owner','operator','auditor'],'costs'=>['owner','auditor'],'billing'=>['owner','auditor'],
 'paypal'=>['owner','auditor'],'jobs'=>['owner','operator','auditor'],'security'=>['owner','auditor'],'audit'=>['owner','auditor'],
 'reports'=>['owner','operator','auditor'],'support'=>['owner','operator'],
];
$e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$crumbs=Breadcrumbs::render([Breadcrumbs::home(),['label'=>$t['crumb']]]);
?><!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — <?=$e($t['crumb'])?></title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="stylesheet" href="/aivisiory/assets/css/page-platform-admin-index.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><?=\AIVisiory\Platform\PlatformAuth::tabScript()?></head><body><main class="shell"><?=$crumbs?><nav class="locale-switch" aria-label="<?=$e($t['switch'])?>"><a href="?lang=en" lang="en">EN</a> · <a href="?lang=ru" lang="ru">RU</a> · <a href="?lang=uk" lang="uk">UA</a></nav><h1><?=$e($t['heading'])?></h1><p><?=$e($t['role'])?>: <?=$e($roleLabel)?> · 2FA</p>
<?php if($isOwner):?><section class="panel"><h2><a href="/aivisiory/admin/providers?lang=<?=$e($lang)?>"><?=$e($t['providers'])?></a></h2><p class="notice"><?=$e($t['providers_note'])?></p></section><section class="panel"><h2><a href="/aivisiory/admin/pricing?lang=<?=$e($lang)?>"><?=$e($t['pricing'])?></a></h2><p class="notice"><?=$e($t['pricing_note'])?></p></section><?php endif;?>
<section class="panel"><h2><?=$e($t['operations'])?></h2><p><?=$e($t['operations_note'])?></p><ul><?php foreach($t['menu'] as $path=>$label):if(!in_array($role,$access[$path]??[],true))continue;?><li><a href="/aivisiory/admin/<?=$e($path)?>?lang=<?=$e($lang)?>"><?=$e($label)?></a></li><?php endforeach;?></ul></section><section class="panel"><h2><?=$e($t['unavailable'])?></h2><p><?=$e($t['unavailable_note'])?></p></section><form method="post" action="/aivisiory/admin/logout"><input type="hidden" name="csrf" value="<?=$e(Security::csrfToken())?>"><input type="hidden" name="lang" value="<?=$e($lang)?>"><button type="submit"><?=$e($t['logout'])?></button></form><p><a href="/aivisiory/admin/refunds?lang=<?=htmlspecialchars($lang??'ru',ENT_QUOTES,'UTF-8')?>">Refunds / Возвраты / Повернення</a></p></main></body></html>
