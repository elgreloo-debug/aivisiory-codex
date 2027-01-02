<?php
declare(strict_types=1);
namespace AIVisiory\Account;
require_once __DIR__.'/AccountText.php';
require_once __DIR__.'/../Google/GoogleSignIn.php';
final class AccountPage {
 public static function render(string $mode,string $locale,string $csrf,string $message='',bool $error=false,string $token='',bool $available=true,string $resume=''):string {
  $t=AccountText::get($locale);$e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $paths=['login'=>'login','register'=>'register','forgot'=>'forgot-password','verify'=>'verify-email','reset'=>'reset-password','resend'=>'resend-verification'];
  $nav='';foreach(['login','register','forgot','resend'] as $key)$nav.='<a href="/aivisiory/'.$paths[$key].'?lang='.$locale.'">'.$e($t[$key]).'</a>';
  $languages='';foreach(['en'=>'EN','ru'=>'RU','uk'=>'UA'] as $lang=>$label)$languages.='<a href="/aivisiory/'.$paths[$mode].'?'.$e(http_build_query(['lang'=>$lang]+($token!==''?['token'=>$token]:[])+($mode==='login'&&$resume!==''?['resume'=>$resume]:[]))).'" lang="'.$lang.'">'.$label.'</a>';
  $fields='<input type="hidden" name="csrf" value="'.$e($csrf).'"><input type="hidden" name="lang" value="'.$locale.'">';
  if($mode==='login'&&$resume!=='')$fields.='<input type="hidden" name="resume" value="'.$e($resume).'">';
  if(in_array($mode,['login','register','forgot','resend'],true))$fields.='<label>'.$e($t['email']).'<input name="email" type="email" required maxlength="254" autocomplete="username"></label>';
  if(in_array($mode,['login','register','reset'],true)){
   $new=$mode!=='login';$fields.='<label>'.$e($t['password']).'<input name="password" type="password" required '.($new?'minlength="12" ':'').'maxlength="1024" autocomplete="'.($new?'new-password':'current-password').'"></label>';
   if($new)$fields.='<label>'.$e($t['password_confirm']).'<input name="password_confirm" type="password" required minlength="12" maxlength="1024" autocomplete="new-password"></label>';
  }
  if($mode==='login')$fields.='<label>'.$e($t['tenant']).'<input name="tenant_id" type="number" min="1" inputmode="numeric"></label>';
  if(in_array($mode,['verify','reset'],true))$fields.='<input type="hidden" name="token" value="'.$e($token).'">';
  $google=$available&&in_array($mode,['login','register'],true)&&\AIVisiory\Google\GoogleSignIn::available()?'<form method="post" action="/aivisiory/google-login-start"><input type="hidden" name="csrf" value="'.$e($csrf).'"><button class="secondary" type="submit">'.$e($t['google']).'</button></form>':'';
  return '<!doctype html><html lang="'.$locale.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>'.$e($t[$mode]).' | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/account.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"></head><body class="cabinet-access"><main><header><a class="brand" href="/aivisiory/'.($locale==='uk'?'ua':$locale).'/">AIVisiory<span>.com</span></a><nav aria-label="'.$e($t['language']).'">'.$languages.'</nav></header><section class="card"><h1>'.$e($t[$mode]).'</h1><p>'.$e($t['intro_'.$mode]).'</p>'.($message!==''?'<p class="notice '.($error?'error':'success').'" role="'.($error?'alert':'status').'">'.$e($message).'</p>':'').($available?'<form method="post" action="/aivisiory/'.$paths[$mode].'?lang='.$locale.'">'.$fields.'<button type="submit">'.$e($t['submit']).'</button></form>':'').$google.'</section><nav class="account-nav" aria-label="'.$e($t['account_nav']).'">'.$nav.'</nav></main></body></html>';
 }
}
