<?php
declare(strict_types=1);
namespace AIVisiory\Finance;
use AIVisiory\Ui\Grid;
final class WalletPage {
 public static function locale(mixed $v):string {return $v==='ua'?'uk':(is_string($v)&&in_array($v,['en','ru','uk'],true)?$v:'en');}
 public static function text(string $lang):array {
  return [
   'en'=>['title'=>'Balance & billing','dashboard'=>'Dashboard','available'=>'Available balance','reserved'=>'Reserved for analyses','transactions'=>'Transactions','topups'=>'Recent top-ups','amount'=>'Amount, USD','add'=>'Top up','minimum'=>'Minimum top-up: $10.00 USD. Pay as you go; no subscription.','disabled'=>'Payments are not connected yet. No payment will be taken.','empty'=>'No transactions yet.','date'=>'Date (UTC)','type'=>'Operation','change'=>'Available balance change','reserve_change'=>'Reserved balance change','more'=>'Older transactions','latest'=>'Latest transactions','invalid'=>'Enter an amount from $10.00 to $1,000,000.00 with up to two decimal places.','csrf'=>'Your form expired. Reload the page and try again.','unavailable'=>'Billing is temporarily unavailable. Please try again later.','low'=>'Low balance. Paid analyses require sufficient available funds.','pending'=>'Pending payment','completed'=>'Completed','TOPUP'=>'Top-up','RESERVE'=>'Analysis reservation','RELEASE'=>'Reservation released','CHARGE_AND_RELEASE'=>'Analysis charge and unused funds released','unknown'=>'Wallet operation'],
   'ru'=>['title'=>'Баланс и платежи','dashboard'=>'Личный кабинет','available'=>'Доступный баланс','reserved'=>'Зарезервировано на анализы','transactions'=>'История операций','topups'=>'Последние пополнения','amount'=>'Сумма, USD','add'=>'Пополнить','minimum'=>'Минимальное пополнение — $10.00 USD. Оплата по использованию, без подписки.','disabled'=>'Платежи пока не подключены. Деньги не будут списаны.','empty'=>'Операций пока нет.','date'=>'Дата (UTC)','type'=>'Операция','change'=>'Изменение доступного баланса','reserve_change'=>'Изменение резерва','more'=>'Предыдущие операции','latest'=>'Последние операции','invalid'=>'Введите сумму от $10.00 до $1 000 000.00, не более двух знаков после точки.','csrf'=>'Срок действия формы истёк. Обновите страницу и повторите попытку.','unavailable'=>'Платежи временно недоступны. Попробуйте позже.','low'=>'Низкий баланс. Для платного анализа нужны доступные средства.','pending'=>'Ожидает оплаты','completed'=>'Завершено','TOPUP'=>'Пополнение','RESERVE'=>'Резерв на анализ','RELEASE'=>'Освобождение резерва','CHARGE_AND_RELEASE'=>'Списание за анализ и возврат остатка резерва','unknown'=>'Операция кошелька'],
   'uk'=>['title'=>'Баланс і платежі','dashboard'=>'Особистий кабінет','available'=>'Доступний баланс','reserved'=>'Зарезервовано на аналізи','transactions'=>'Історія операцій','topups'=>'Останні поповнення','amount'=>'Сума, USD','add'=>'Поповнити','minimum'=>'Мінімальне поповнення — $10.00 USD. Оплата за використання, без підписки.','disabled'=>'Платежі поки не підключені. Гроші не будуть списані.','empty'=>'Операцій поки немає.','date'=>'Дата (UTC)','type'=>'Операція','change'=>'Зміна доступного балансу','reserve_change'=>'Зміна резерву','more'=>'Попередні операції','latest'=>'Останні операції','invalid'=>'Введіть суму від $10.00 до $1 000 000.00, не більше двох знаків після крапки.','csrf'=>'Строк дії форми минув. Оновіть сторінку та спробуйте ще раз.','unavailable'=>'Платежі тимчасово недоступні. Спробуйте пізніше.','low'=>'Низький баланс. Для платного аналізу потрібні доступні кошти.','pending'=>'Очікує оплати','completed'=>'Завершено','TOPUP'=>'Поповнення','RESERVE'=>'Резерв на аналіз','RELEASE'=>'Вивільнення резерву','CHARGE_AND_RELEASE'=>'Списання за аналіз і повернення залишку резерву','unknown'=>'Операція гаманця'],
  ][$lang];
 }
 public static function money(int $cents):string {
  // Split the decimal representation without float rounding (including large balances).
  $s=(string)$cents;$negative=str_starts_with($s,'-');if($negative)$s=substr($s,1);$s=str_pad($s,3,'0',STR_PAD_LEFT);
  return ($negative?'-':'').'$'.substr($s,0,-2).'.'.substr($s,-2);
 }
 public static function operations(string $lang):array {
  $labels=self::text($lang);
  $labels['TOPUP_RETURN']=match($lang){'ru'=>'Возврат пополнения','uk'=>'Повернення поповнення',default=>'Top-up reversal'};
  return array_intersect_key($labels,array_flip(['TOPUP','RESERVE','RELEASE','CHARGE_AND_RELEASE','TOPUP_RETURN','unknown']));
 }
 public static function transactions(array $data,string $lang,?Grid $grid=null,int $before=0):string {
  $t=self::text($lang);$events=self::operations($lang);
  $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $rows='';
  foreach($data['rows'] as $r){
   $rows.='<tr><td>'.$e($r['created_at']).'</td><td>'.$e($events[$r['event_type']]??$events['unknown']).'</td>'
    .'<td>'.$e(self::money((int)$r['available_delta_cents'])).'</td><td>'.$e(self::money((int)$r['reserved_delta_cents'])).'</td></tr>';
  }
  if(!$grid)return ($data['tools']??'').($rows===''?'<p>'.$e($t['empty']).'</p>':'<div class="table-scroll" tabindex="0" role="region" aria-label="'.$e($t['transactions']).'"><table><thead><tr><th>'.$e($t['date']).'</th><th>'.$e($t['type']).'</th><th>'.$e($t['change']).'</th><th>'.$e($t['reserve_change']).'</th></tr></thead><tbody>'.$rows.'</tbody></table></div>');
  $notice='';
  if(($data['newer']??false)||$before>0){
   $label=match($lang){'ru'=>'Показать последние операции','uk'=>'Показати останні операції',default=>'Show latest transactions'};
   $notice='<p><a href="?lang='.$lang.'#grid_rows">'.$label.'</a></p>';
  }
  $hint=match($lang){'ru'=>'Операция, дата или сумма','uk'=>'Операція, дата або сума',default=>'Operation, date or amount'};
  return $grid->liveTable(['lang'=>$lang,'before'=>$before,'through'=>$data['through']??0],$data['total']??0,
   $t['transactions'],$grid->labels(),$rows,$t['empty'],$hint,$notice);
 }
 public static function render(array $data,string $lang,string $csrf,string $message=''):string {
  $lang=self::locale($lang);$t=self::text($lang);$e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$base='/aivisiory/dashboard';
  $nav='';foreach(['en'=>'EN','ru'=>'RU','uk'=>'UA'] as $code=>$label)$nav.='<a href="'.$base.'/wallet?lang='.$code.'" lang="'.$code.'">'.$label.'</a> ';
  $transactions=$data['history']??self::transactions($data,$lang);
  $topups='';foreach($data['topups'] as $r)$topups.='<li>'.$e($r['created_at']).' · '.$e(self::money((int)$r['amount_cents'])).' · '.$e(self::topUpStatus($r,$lang,$t)).'</li>';
  return '<!doctype html><html lang="'.$lang.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>'.$e($t['title']).' | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="stylesheet" href="/aivisiory/assets/css/wallet.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script><link rel="stylesheet" href="/aivisiory/assets/css/grid.css"></head><body><header class="top"><a class="brand" href="'.$base.'?lang='.$lang.'">AIVisiory<span>.com</span></a><nav><a href="'.$base.'?lang='.$lang.'">'.$e($t['dashboard']).'</a>'.$nav.'</nav></header><main class="shell"><h1>'.$e($t['title']).'</h1><p class="page-purpose">'.(match($lang){'ru'=>'Проверьте баланс и историю операций, чтобы планировать расходы на анализ.','uk'=>'Перевірте баланс та історію операцій, щоб планувати витрати на аналіз.',default=>'Check your balance and transaction history to plan your analysis budget.'}).'</p>'.($message!==''?'<p class="notice" role="alert">'.$e($message).'</p>':'').(isset($data['practice'])?PracticeWallet::render($data['practice'],$lang,$csrf):'').'<div class="summary"><section class="metric"><h2>'.$e($t['available']).'</h2><strong id="available-balance">'.$e(self::money($data['available_cents'])).'</strong><small>USD</small></section><section class="metric"><h2>'.$e($t['reserved']).'</h2><strong>'.$e(self::money($data['reserved_cents'])).'</strong><small>USD</small></section></div>'.($data['available_cents']<1000?'<p class="notice">'.$e($t['low']).'</p>':'').(isset($data['budget'])?SpendingLimit::form($data['budget'],$lang,$csrf):'').'<section class="panel"><h2>'.$e($t['add']).'</h2><p>'.$e($t['minimum']).'</p>'.((isset($data['live'])||isset($data['sandbox']))?self::checkout($data['live']??$data['sandbox'],$lang,$csrf,isset($data['live'])):'<p id="payment-status" role="status">'.$e($t['disabled']).'</p><form method="post" action="'.$base.'/wallet?lang='.$lang.'"><input type="hidden" name="csrf" value="'.$e($csrf).'"><label for="topup-amount">'.$e($t['amount']).'</label><input id="topup-amount" name="amount" type="number" min="10" max="1000000" step="0.01" value="10.00" required aria-describedby="payment-status"><button type="submit" disabled aria-describedby="payment-status">'.$e($t['add']).'</button></form>').'</section><section class="panel"><h2>'.$e($t['transactions']).'</h2>'.$transactions.'<nav><a href="'.$base.'/transactions?lang='.$lang.'">'.$e($t['latest']).'</a> '.($data['next']>0?'<a rel="next" href="'.$base.'/transactions?lang='.$lang.'&amp;before='.$data['next'].'">'.$e($t['more']).'</a>':'').'</nav></section><section class="panel"><h2>'.$e($t['topups']).'</h2>'.($topups!==''?'<ul>'.$topups.'</ul>':'<p>'.$e($t['empty']).'</p>').'</section></main></body></html>';
 }
 private static function topUpStatus(array $row,string $lang,array $text):string {
  [$declined,$partial,$full]=match($lang){
   'ru'=>['Платёж отклонён','Частичный возврат','Полный возврат'],
   'uk'=>['Платіж відхилено','Часткове повернення','Повне повернення'],
   default=>['Payment declined','Partial refund','Full refund']
  };
  if($row['state']!=='COMPLETED')return !empty($row['declined'])?$declined:$text['pending'];
  $returned=(int)($row['returned_cents']??0);
  if($returned===0)return $text['completed'];
  return ($returned===(int)$row['amount_cents']?$full:$partial).' '.self::money($returned);
 }
 private static function checkout(array $data,string $lang,string $csrf,bool $live):string {
  [$label,$start,$approve,$confirm,$paid,$cancel,$retry]=match($lang){
   'ru'=>['Виртуальные средства. После согласия в PayPal вернитесь и подтвердите пополнение.','Создать тестовый заказ','Перейти в PayPal','Подтвердить пополнение','Тестовое пополнение подтверждено.','Оплата отменена в браузере. Проверьте историю операций.','Статус не подтверждён. Проверьте историю и повторите подтверждение того же заказа.'],
   'uk'=>['Віртуальні кошти. Після згоди в PayPal поверніться та підтвердьте поповнення.','Створити тестове замовлення','Перейти в PayPal','Підтвердити поповнення','Тестове поповнення підтверджено.','Оплату скасовано в браузері. Перевірте історію операцій.','Статус не підтверджено. Перевірте історію та повторіть підтвердження того самого замовлення.'],
   default=>['Virtual funds. After approval in PayPal, return here to confirm your top-up.','Create test order','Continue to PayPal','Confirm top-up','Sandbox top-up confirmed.','Checkout cancelled in browser. Check your history.','Status unconfirmed. Check your history and retry the same order.']
  };
  if($live){
   [$label,$start,$confirm,$paid]=match($lang){
    'ru'=>['Реальные деньги. После одобрения в PayPal вернитесь и подтвердите сумму здесь.','Создать заказ','Оплатить','Пополнение подтверждено.'],
    'uk'=>['Справжні кошти. Після схвалення в PayPal поверніться та підтвердьте суму тут.','Створити замовлення','Сплатити','Поповнення підтверджено.'],
    default=>['Real payment. After PayPal approval, return here to confirm the amount.','Create order','Pay','Top-up confirmed.']
   };
  }
  $prefix=$live?'paypal_live_':'paypal_';
  $host=$live?'www.paypal.com':'www.sandbox.paypal.com';
  $message=match($data['notice']){'paid'=>$paid,'cancel'=>$cancel,'retry'=>$retry,default=>''};
  $form='<form method="post" action="/aivisiory/dashboard/wallet?lang='.$lang.'"><input type="hidden" name="csrf" value="'.htmlspecialchars($csrf,ENT_QUOTES).'">';
  $html='<h3>PayPal '.($live?'Live':'Sandbox').'</h3><p role="status">'.$label.' '.$message.'</p>';
  $creditNotice=match($lang){
   'ru'=>'AIVisiory зачислит всю подтверждённую сумму в USD. Доплаты за PayPal нет.',
   'uk'=>'AIVisiory зарахує всю підтверджену суму в USD. Доплати за PayPal немає.',
   default=>'AIVisiory credits the full confirmed USD amount. There is no extra charge for PayPal.'
  };
  $html.='<p class="wallet-credit-notice">'.$creditNotice.'</p>';
  $statuses=match($lang){
   'ru'=>['REVIEW'=>'Требуется сверка','DECLINED'=>'Платёж отклонён','REFUNDED'=>'Возврат учтён','REVERSED'=>'Платёж отозван'],
   'uk'=>['REVIEW'=>'Потрібне звіряння','DECLINED'=>'Платіж відхилено','REFUNDED'=>'Повернення враховано','REVERSED'=>'Платіж відкликано'],
   default=>['REVIEW'=>'Review required','DECLINED'=>'Payment declined','REFUNDED'=>'Refund reconciled','REVERSED'=>'Payment reversed']
  };
  foreach($data['events']??[] as $event){
   $html.='<p>'.htmlspecialchars($event['provider_order_id'],ENT_QUOTES).' · '.$statuses[$event['verification_state']].'</p>';
  }
  foreach($data['pending'] as $entry){
   $order=$entry['provider_order_id'];
   if(!preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$order))continue;
   $html.=$form.'<input type="hidden" name="order" value="'.$order.'"><p>'.
    ($order===$data['selected']?'→ ':'').self::money((int)$entry['amount_cents']).' · '.htmlspecialchars($order,ENT_QUOTES).'</p>'.
    '<a rel="noreferrer" href="https://'.$host.'/checkoutnow?token='.$order.'">'.$approve.'</a> '.
    '<button name="action" value="'.$prefix.'confirm">'.$confirm.($live?' '.self::money((int)$entry['amount_cents']):'').'</button></form>';
  }
  return $html.$form.'<input type="hidden" name="key" value="'.bin2hex(random_bytes(16)).'">'.
   '<label>'.self::text($lang)['amount'].' <input name="amount" type="number" min="10" max="1000000" step="0.01" value="10.00" required></label>'.
   '<button name="action" value="'.$prefix.'start">'.$start.'</button></form>';
 }
}
