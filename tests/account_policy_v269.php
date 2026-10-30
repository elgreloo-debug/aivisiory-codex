<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Auth.php';require_once __DIR__.'/../src/Account/MailOutbox.php';require_once __DIR__.'/../src/Account/AccountPage.php';
use AIVisiory\Auth\Auth;use AIVisiory\Account\MailOutbox;use AIVisiory\Account\AccountText;use AIVisiory\Account\AccountPage;
function must269(bool $ok,string $name):void {if(!$ok)throw new RuntimeException($name);}
function reject269(callable $f):void {try{$f();}catch(RuntimeException|InvalidArgumentException $e){return;}throw new LogicException('Expected rejection');}
putenv('AIVISIORY_ENV=test');putenv('AIVISIORY_PUBLIC_URL=http://127.0.0.1:8080/aivisiory');putenv('AIVISIORY_MAIL_ENCRYPTION_KEY='.str_repeat('a',64));MailOutbox::assertConfigured();
foreach(['http://evil.example/aivisiory','https://user:pass@example.org/aivisiory','https://example.org/aivisiory?redirect=evil','https://example.org/wrong','https://example.org/aivisiory#secret'] as $url){putenv('AIVISIORY_PUBLIC_URL='.$url);reject269(fn()=>MailOutbox::baseUrl());}
putenv('AIVISIORY_PUBLIC_URL=https://example.org/aivisiory');putenv('AIVISIORY_ENV=production');MailOutbox::assertConfigured();
putenv('AIVISIORY_PUBLIC_URL=http://127.0.0.1:8080/aivisiory');reject269(fn()=>MailOutbox::baseUrl());
reject269(fn()=>MailOutbox::decode(str_repeat('x',40)));
foreach(['short','пароль','abcdefghijk',str_repeat('x',1025)] as $password)reject269(fn()=>Auth::passwordHash($password));
$long=str_repeat('x',72).'first-tail';
if(defined('PASSWORD_ARGON2ID')){must269(Auth::verify($long,Auth::passwordHash($long)),'long password verified');must269(!Auth::verify(str_repeat('x',72).'other-tail',Auth::passwordHash($long)),'no bcrypt truncation');}
$keys=array_keys(AccountText::get('en'));foreach(['en','ru','uk'] as $locale){must269(array_keys(AccountText::get($locale))===$keys,'locale coverage');foreach(['login','register','forgot','verify','reset','resend'] as $mode){$html=AccountPage::render($mode,$locale,str_repeat('a',64),'test <script>bad</script>',true,str_repeat('b',64));must269(str_contains($html,'<html lang="'.$locale.'">'),'language');must269(!str_contains($html,'<script>bad</script>'),'escaped message');must269(!str_contains($html,'<style>'),'CSP external stylesheet');}}
echo "PASS account policy: trusted URLs, ciphertext validation, password limits, long-password integrity and localized safe forms\n";
