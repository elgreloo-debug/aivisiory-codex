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
require_once __DIR__.'/../src/Finance/PracticeWallet.php';
use AIVisiory\Finance\PracticeWallet;
require_once __DIR__.'/../src/Finance/SandboxCheckout.php';
require_once __DIR__.'/../src/Finance/PayPalLiveCheckout.php';
use AIVisiory\Finance\{SandboxCheckout,PayPalSandbox,PayPalLiveCheckout};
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
 $through=$_GET['through']??'0';
 if(!is_string($through)||!preg_match('/^(0|[1-9][0-9]*)$/D',$through)||filter_var($through,FILTER_VALIDATE_INT)===false)throw new InvalidArgumentException('INVALID_CURSOR');
 $columns=['date'=>$t['date'],'type'=>$t['type'],'change'=>$t['change'],'reserve'=>$t['reserve_change']];
 $grid=new Grid($_GET,$lang,20,$columns);
 $sandbox=PayPalSandbox::webEnabled($db);
 $live=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'
    &&strtolower((string)($_SERVER['HTTP_HOST']??''))==='app.aivisiory.com'
    &&PayPalLiveCheckout::enabled($db);
 $actionPrefix=$live?'paypal_live_':'paypal_';
 $notice='';
 if($method==='POST'){
  Security::requireCsrf($_POST['csrf']??null);
  if(!preg_match('~^application/x-www-form-urlencoded(?:\s*;|$)~i',(string)($_SERVER['CONTENT_TYPE']??'')))throw new InvalidArgumentException('INVALID_FORM');
  if (($_POST['action']??'')==='practice') {
   if ($live||!PracticeWallet::enabled()) throw new InvalidArgumentException('DEMO_DISABLED');
   PracticeWallet::handle($_SESSION,$identity,$_POST);
   header('Location: /aivisiory/dashboard/wallet?lang='.$lang.'#practice-wallet',true,303);
   exit;
  } elseif (($_POST['action']??'')==='limit') {
   try {
    \AIVisiory\Finance\SpendingLimit::update($db,$identity['user_id'],$_POST['monthly_limit']??null,$_POST['version']??null);
    $message=match($lang){'ru'=>'Лимит сохранён.','uk'=>'Ліміт збережено.',default=>'Limit saved.'};
   } catch (InvalidArgumentException|DomainException $error) {
    http_response_code($error instanceof DomainException?409:422);
    $message=match($lang){'ru'=>'Лимит не сохранён. Проверьте текущий баланс и сумму от 0 до 1 000 000 USD, затем повторите.','uk'=>'Ліміт не збережено. Перевірте баланс і суму від 0 до 1 000 000 USD та повторіть.',default=>'Limit not saved. Check the current balance and enter 0 to 1,000,000 USD, then retry.'};
   }
  } elseif(($sandbox||$live) && in_array($_POST['action']??'', [$actionPrefix.'start',$actionPrefix.'confirm'],true)) {
   $checkout=$live?new PayPalLiveCheckout($db):new SandboxCheckout($db);
   try{
    if($_POST['action']===$actionPrefix.'start'){
     $key=$_POST['key']??null;
     if(!is_string($key))throw new InvalidArgumentException('INVALID_KEY');
     $order=$checkout->begin($identity['user_id'],$_POST['amount']??null,$key,$lang);
     $_SESSION['paypal_order']=$order;
     header('Location: /aivisiory/dashboard/wallet?lang='.$lang.'&paypal=approve',true,303);
    }else{
     $token=$_POST['order']??null;
     if(!is_string($token)||!preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$token))throw new InvalidArgumentException('INVALID_ORDER');
     $checkout->confirm($identity['user_id'],$token);
     unset($_SESSION['paypal_order']);
     $_SESSION['paypal_paid']=$identity['user_id'];
     header('Location: /aivisiory/dashboard/wallet?lang='.$lang,true,303);
    }
    exit;
   }catch(InvalidArgumentException $error){throw $error;}
   catch(Throwable $error){http_response_code(503);$notice='retry';}
  } else {
  WalletTopUpRepository::amount($_POST['amount']??null);
  // No intent, provider call, or credit is created while the payment adapter is disabled.
  http_response_code(503);$message=$t['disabled'];
  }
 }
 $data=WalletReadRepository::read($db,$identity['user_id'],(int)$before,$grid,(int)$through);
 if($sandbox||$live){
  $mode=$_GET['paypal']??'';
  if($notice===''&&($_SESSION['paypal_paid']??null)===$identity['user_id'])$notice='paid';
  unset($_SESSION['paypal_paid']);
  if($mode==='cancel')$notice='cancel';
  $selected=$mode==='approve'?($_SESSION['paypal_order']??null):($_GET['token']??null);
  if(!is_string($selected)||!preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$selected))$selected=null;
  $pending=$db->prepare("SELECT t.provider_order_id,t.amount_cents FROM wallet_topups t
    JOIN wallet_accounts w ON w.id=t.wallet_id WHERE w.user_id=? AND t.state='PENDING'
    AND t.idempotency_key LIKE ? AND t.provider_order_id IS NOT NULL
    AND NOT EXISTS (SELECT 1 FROM payment_webhook_events e WHERE e.provider=CONCAT(?,t.id)
      AND e.verification_state='DECLINED')
    ORDER BY (t.provider_order_id=?) DESC,t.id DESC LIMIT 20");
  $provider=$live?'pp-live:':'pp-sb:';
  $pending->execute([$identity['user_id'],$live?'live:%':'web:%',$provider,$selected]);
  $events=$db->prepare("SELECT e.verification_state,t.provider_order_id FROM payment_webhook_events e
    JOIN wallet_topups t ON e.provider=CONCAT(?,t.id)
    JOIN wallet_accounts w ON w.id=t.wallet_id WHERE w.user_id=? AND (t.state='PENDING' OR e.verification_state<>'DECLINED')
    AND e.verification_state IN ('REVIEW','DECLINED','REFUNDED','REVERSED')
    ORDER BY e.id DESC LIMIT 5");
  $events->execute([$provider,$identity['user_id']]);
  $data[$live?'live':'sandbox']=['events'=>$events->fetchAll(PDO::FETCH_ASSOC),'pending'=>$pending->fetchAll(PDO::FETCH_ASSOC),'selected'=>$selected,'notice'=>$notice];
 }
 if(!$live&&PracticeWallet::enabled())$data['practice']=PracticeWallet::handle($_SESSION,$identity,[]);
 if($data['reset']??false)$grid=new Grid(['grid_page'=>'1']+$_GET,$lang,20,$columns);
 if($data['rows'])$data['tools']=$grid->controls(['lang'=>$lang,'before'=>$before,'through'=>$data['through']],$data['total']);
 if(($data['newer']??false)||$before!=='0'){
  $label=match($lang){'ru'=>'Показать последние операции','uk'=>'Показати останні операції',default=>'Show latest transactions'};
  $data['tools']='<p><a href="?lang='.$lang.'#grid_rows">'.$label.'</a></p>'.($data['tools']??'');
 }
}catch(Throwable $e){
 http_response_code($e->getMessage()==='CSRF_INVALID'?403:($e instanceof InvalidArgumentException?422:503));
 $message=$t[$e->getMessage()==='CSRF_INVALID'?'csrf':($e instanceof InvalidArgumentException?'invalid':'unavailable')];
 $data=['available_cents'=>0,'reserved_cents'=>0,'rows'=>[],'topups'=>[],'next'=>0];
 // On failed reads do not display fabricated zero balances.
 echo '<!doctype html><html lang="'.$lang.'"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.htmlspecialchars($t['title'],ENT_QUOTES,'UTF-8').'</title><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><body class="cabinet-access"><main><header><strong>AIVisiory.com</strong></header><section class="card"><p role="alert">'.htmlspecialchars($message,ENT_QUOTES,'UTF-8').'</p></section></main></body></html>';exit;
}
echo WalletPage::render($data,$lang,Security::csrfToken(),$message);
