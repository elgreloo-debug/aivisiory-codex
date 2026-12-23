<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Ui/Grid.php';
use AIVisiory\Ui\Grid;

require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Finance/WalletReadRepository.php';
require_once __DIR__.'/../src/Finance/WalletTopUpRepository.php';
require_once __DIR__.'/../src/Finance/WalletPage.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Finance\WalletReadRepository;
use AIVisiory\Finance\WalletTopUpRepository;
use AIVisiory\Finance\WalletPage;
Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
if((int)($_SERVER['CONTENT_LENGTH']??0)>16384){http_response_code(413);exit;}
$lang=WalletPage::locale($_GET['lang']??'en');$t=WalletPage::text($lang);
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{Security::requireIdentity($_SESSION);SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);}
catch(Throwable $e){if(in_array($e->getMessage(),['UNAUTHENTICATED','SESSION_EXPIRED'],true)){header('Location: /aivisiory/login?lang='.$lang,true,303);}else{http_response_code(503);echo htmlspecialchars($t['unavailable'],ENT_QUOTES,'UTF-8');}exit;}
$message='';
try{
 $db=Db::connect();$before=$_GET['before']??'0';
 if(!is_string($before)||!preg_match('/^(0|[1-9][0-9]*)$/D',$before)||filter_var($before,FILTER_VALIDATE_INT)===false)throw new InvalidArgumentException('INVALID_CURSOR');
 if($method==='POST'){
  Security::requireCsrf($_POST['csrf']??null);
  if(!preg_match('~^application/x-www-form-urlencoded(?:\s*;|$)~i',(string)($_SERVER['CONTENT_TYPE']??'')))throw new InvalidArgumentException('INVALID_FORM');
  if (($_POST['action']??'')==='limit') {
   try {
    \AIVisiory\Finance\SpendingLimit::update($db,$identity['user_id'],$_POST['monthly_limit']??null,$_POST['version']??null);
    $message=match($lang){'ru'=>'Лимит сохранён.','uk'=>'Ліміт збережено.',default=>'Limit saved.'};
   } catch (InvalidArgumentException|DomainException $error) {
    http_response_code($error instanceof DomainException?409:422);
    $message=match($lang){'ru'=>'Лимит не сохранён. Проверьте текущий баланс и сумму от 0 до 1 000 000 USD, затем повторите.','uk'=>'Ліміт не збережено. Перевірте баланс і суму від 0 до 1 000 000 USD та повторіть.',default=>'Limit not saved. Check the current balance and enter 0 to 1,000,000 USD, then retry.'};
   }
  } else {
  WalletTopUpRepository::amount($_POST['amount']??null);
  // No intent, provider call, or credit is created while the payment adapter is disabled.
  http_response_code(503);$message=$t['disabled'];
  }
 }
 $data=WalletReadRepository::read($db,$identity['user_id'],(int)$before);
 $grid=new Grid($_GET,$lang,20,['date'=>$t['date'],'type'=>$t['type'],'change'=>$t['change'],'reserve'=>$t['reserve_change']]);
 if($data['rows']){
  $order=$grid->order(['date'=>'l.created_at','type'=>'l.event_type','change'=>'l.available_delta_cents','reserve'=>'l.reserved_delta_cents'],'l.id DESC');
  $stmt=$db->prepare("SELECT COUNT(*) OVER() AS total,l.id,l.created_at,l.event_type,l.available_delta_cents,l.reserved_delta_cents
     FROM wallet_ledger l JOIN wallet_accounts a ON a.id=l.wallet_id WHERE a.user_id=? AND a.currency='USD' AND l.id<?
     ORDER BY $order LIMIT $grid->limit OFFSET $grid->offset");
  $stmt->execute([$identity['user_id'],$before?:PHP_INT_MAX]);
  $data['rows']=$stmt->fetchAll(PDO::FETCH_ASSOC);
  $data['tools']=$grid->controls(['lang'=>$lang,'before'=>$before],(int)($data['rows'][0]['total']??0));
  $data['next']=0;
 }
}catch(Throwable $e){
 http_response_code($e->getMessage()==='CSRF_INVALID'?403:($e instanceof InvalidArgumentException?422:503));
 $message=$t[$e->getMessage()==='CSRF_INVALID'?'csrf':($e instanceof InvalidArgumentException?'invalid':'unavailable')];
 $data=['available_cents'=>0,'reserved_cents'=>0,'rows'=>[],'topups'=>[],'next'=>0];
 // On failed reads do not display fabricated zero balances.
 echo '<!doctype html><html lang="'.$lang.'"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.htmlspecialchars($t['title'],ENT_QUOTES,'UTF-8').'</title><p role="alert">'.htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</p></html>';exit;
}
echo WalletPage::render($data,$lang,Security::csrfToken(),$message);
