<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Platform/PlatformAuth.php';
require_once __DIR__.'/../../src/Platform/ProviderVault.php';
require_once __DIR__.'/../../src/Platform/ProviderProfiles.php';
require_once __DIR__.'/../../src/Platform/ProviderDiagnostics.php';
require_once __DIR__.'/../../src/Platform/ProviderConnectionResult.php';
require_once __DIR__.'/../../src/Platform/AdminLocale.php';
require_once __DIR__.'/../../src/Navigation/Breadcrumbs.php';
use AIVisiory\Security\Security;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Platform\PlatformAuth;
use AIVisiory\Platform\ProviderProfiles;
use AIVisiory\Platform\ProviderDiagnostics;
use AIVisiory\Platform\AdminLocale;
use AIVisiory\Navigation\Breadcrumbs;
Security::headers();
header('Cache-Control: no-store, no-cache, must-revalidate');header('Pragma: no-cache');
header('Content-Type: text/html; charset=utf-8');header('Referrer-Policy: no-referrer');
session_name('AIVISIORY_PLATFORM');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$lang=AdminLocale::resolve($_GET['lang']??$_POST['lang']??'ru');$t=AdminLocale::copy('providers',$lang);
try {
 $identity=PlatformAuth::requireSession($_SESSION);
 $db=Db::connect();$q=$db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=?');
 $q->execute([$identity['id']]);$admin=$q->fetch(PDO::FETCH_ASSOC);
 if(!$admin || !(bool)$admin['enabled'] || $admin['role']!=='owner' || $identity['role']!=='owner')throw new RuntimeException('FORBIDDEN');
} catch(Throwable $e){http_response_code(403);exit($t['denied']);}
$message='';$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 try {
  Security::requireCsrf($_POST['csrf']??null);
  $provider=(string)($_POST['provider']??'');$action=(string)($_POST['action']??'');
  if($action==='save'){
   $input=$_POST['fields']??[];if(!is_array($input))throw new InvalidArgumentException('INVALID_FIELDS');
   ProviderProfiles::save($db,$provider,$input,(int)$identity['id']);$message=$t['saved'];
  }elseif($action==='diagnose'){
   try{$profile=ProviderProfiles::load($db,$provider);$result=ProviderDiagnostics::inspect($provider,$profile);}catch(Throwable $e){$result=ProviderDiagnostics::inspect($provider,[],false);}
   ProviderDiagnostics::store($db,$provider,(int)$identity['id'],$result);$message=$t['diagnosed'];
  }elseif($action==='live_probe'){
   $message=$t['probe_disabled'];
  }elseif($action==='remove'){
   ProviderProfiles::remove($db,$provider,(int)$identity['id']);$message=$t['removed'];
  }else throw new InvalidArgumentException('INVALID_ACTION');
 }catch(Throwable $e){error_log('Provider profile update failed: '.get_class($e));$error=$t['error'];}
}elseif($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);header('Allow: GET, POST');exit;}
try{$statuses=ProviderProfiles::statuses($db);$diagnostics=ProviderDiagnostics::latest($db);}catch(Throwable $e){http_response_code(503);exit($t['unavailable']);}
$h=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$crumbs=Breadcrumbs::render([Breadcrumbs::home(),['label'=>$t['back'],'url'=>'/aivisiory/admin?lang='.$lang],['label'=>$t['crumb']]]);
$names=['groq'=>'Groq','anthropic'=>'Anthropic / Claude','dataforseo'=>'DataForSEO','google'=>'Google OAuth / GSC / GA4','paypal'=>'PayPal'];
$stateText=static function(?array $diag) use($t):string { $key=match($diag['status']??''){ 'error'=>'status_error','incomplete'=>'incomplete','connected'=>'connected',default=>'not_checked'};return $t[$key]; };
?>
<!doctype html><html lang="<?=$h($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — <?=$h($t['title'])?></title><link rel="stylesheet" href="/aivisiory/assets/css/page-platform-admin-providers.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><?=\AIVisiory\Platform\PlatformAuth::tabScript()?></head><body><main><?=$crumbs?>
<nav class="locale-switch" aria-label="<?=$h($t['switch'])?>"><a href="?lang=en" lang="en">EN</a> · <a href="?lang=ru" lang="ru">RU</a> · <a href="?lang=uk" lang="uk">UA</a></nav>
<h1><?=$h($t['title'])?></h1><p><?=$h($t['intro'])?></p><p class="muted"><?=$h($t['caution'])?></p>
<?php if($message!==''):?><p role="status"><?=$h($message)?></p><?php endif;?><?php if($error!==''):?><p class="error" role="alert"><?=$h($error)?></p><?php endif;?>
<?php foreach(ProviderProfiles::FIELDS as $provider=>$fields):$status=$statuses[$provider]??null;$diag=$diagnostics[$provider]??null;?>
<section class="panel"><h2><?=$h($names[$provider]??$provider)?></h2>
<p class="muted"><?=$status?$h($t['configured']).' · '.$h((string)$status['updated_at']):$h($t['not_configured'])?></p>
<div class="diag <?=$h((string)($diag['status']??'not_tested'))?>" role="status"><strong><?=$h($t['status'])?>: <?=$h($stateText($diag))?></strong><p><?=$h((string)($diag['detail']??$t['run_diagnostic']))?></p><?php if($diag):?><p class="muted"><?=$h($t['code'])?>: <?=$h((string)$diag['error_code'])?> · <?=$h($t['checked'])?>: <?=$h((string)$diag['checked_at'])?></p><?php endif;?></div>
<form method="post"><input type="hidden" name="csrf" value="<?=$h(Security::csrfToken())?>"><input type="hidden" name="lang" value="<?=$h($lang)?>"><input type="hidden" name="provider" value="<?=$h($provider)?>"><input type="hidden" name="action" value="diagnose"><button type="submit"><?=$h($t['diagnose'])?></button></form>
<?php if(in_array($provider,['groq','anthropic'],true)):?><p class="muted" role="note"><?=$h($t['probe_disabled'])?></p><?php endif;?>
<form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?=$h(Security::csrfToken())?>"><input type="hidden" name="lang" value="<?=$h($lang)?>"><input type="hidden" name="provider" value="<?=$h($provider)?>"><input type="hidden" name="action" value="save"><div class="fields">
<?php foreach($fields as $field=>$type):?><label><?=$h($t['field'][$field]??ucwords(str_replace('_',' ',$field)))?> <span class="muted"><?=$type==='secret'?' · '.$h($t['secret']):''?></span>
<?php if($type==='environment'):?><select name="fields[<?=$h($field)?>]"><option value=""><?=$h($t['mode'])?></option><option value="sandbox"><?=$h($t['sandbox'])?></option><option value="live"><?=$h($t['live'])?></option></select></label>
<?php else:?><input type="<?=$type==='secret'?'password':'text'?>" name="fields[<?=$h($field)?>]" maxlength="4096" <?=$type==='secret'?'autocomplete="new-password"':''?> placeholder="<?=$h($type==='secret'?$t['keep']:$t['new'])?>"></label><?php endif;?>
<?php endforeach;?></div><div class="actions"><button type="submit"><?=$h($t['save'])?></button></div></form>
<?php if($status):?><form method="post" onsubmit="return confirm(<?=json_encode($t['confirm_remove'],JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)?>)"><input type="hidden" name="csrf" value="<?=$h(Security::csrfToken())?>"><input type="hidden" name="lang" value="<?=$h($lang)?>"><input type="hidden" name="provider" value="<?=$h($provider)?>"><input type="hidden" name="action" value="remove"><button class="danger" type="submit"><?=$h($t['remove'])?></button></form><?php endif;?></section><?php endforeach;?>
<p><a href="/aivisiory/admin?lang=<?=$h($lang)?>">← <?=$h($t['back'])?></a></p></main></body></html>
