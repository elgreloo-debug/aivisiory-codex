<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Account/AccountPage.php';
use AIVisiory\Account\{AccountPage,AccountText};
$n=0;function av(bool $value):void{global $n;if(!$value)throw new RuntimeException('ACCOUNT_UNAVAILABLE_VIEW_FAILED_'.$n);$n++;}
$old=libxml_use_internal_errors(true);
try{
 foreach(['en','ru','uk'] as $locale){
  foreach(['login','register','forgot','verify','reset','resend'] as $mode){
   $normal=AccountPage::render($mode,$locale,str_repeat('a',64));$dom=new DOMDocument();$dom->loadHTML($normal);$xp=new DOMXPath($dom);
   av($xp->evaluate('string(//header/nav/@aria-label)')===['en'=>'Language','ru'=>'Язык','uk'=>'Мова'][$locale]);
   av($xp->evaluate('string(//nav[@class="account-nav"]/@aria-label)')===['en'=>'Account','ru'=>'Аккаунт','uk'=>'Обліковий запис'][$locale]);
   av($dom->getElementsByTagName('form')->length===1&&!str_contains($normal,'/google-login-start'));
   av($xp->evaluate('string(//input[@name="csrf"]/@value)')===str_repeat('a',64));
  }
  $text=AccountText::get($locale)['unavailable'];av($text!==''&&!str_contains($text,'UNAVAILABLE'));
  $html=AccountPage::render('login',$locale,'must-not-leak',$text,true,'',false);$dom=new DOMDocument();$dom->loadHTML($html);$xp=new DOMXPath($dom);
  av($dom->getElementsByTagName('form')->length===0&&$dom->getElementsByTagName('input')->length===0&&$dom->getElementsByTagName('button')->length===0);
  av($xp->evaluate('string(//*[@role="alert"])')===$text);
  av($xp->evaluate('string(/html/@lang)')===$locale);
  av($xp->query('//nav//a[@href]')->length>=3&&!str_contains($html,'must-not-leak'));
 }
 av(AccountText::locale('ua')==='uk');
 echo json_encode(['status'=>'PASS','checks'=>$n]).PHP_EOL;
}finally{libxml_clear_errors();libxml_use_internal_errors($old);}
