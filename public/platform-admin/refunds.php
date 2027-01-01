<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Platform/PlatformAuth.php';require_once __DIR__.'/../../src/Platform/AdminLocale.php';require_once __DIR__.'/../../src/Finance/OperatorWalletActions.php';
require_once __DIR__.'/../../src/Finance/OperatorWalletQuery.php';
use AIVisiory\Finance\OperatorWalletQuery;
use AIVisiory\Security\Security;use AIVisiory\Platform\PlatformAuth;use AIVisiory\Infrastructure\Db;use AIVisiory\Finance\OperatorWalletActions;
require_once __DIR__.'/../../src/Platform/OperatorList.php';
use AIVisiory\Platform\OperatorList;
Security::headers();header('Cache-Control: no-store');header('Content-Type: text/html; charset=utf-8');if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
$lang=\AIVisiory\Platform\AdminLocale::resolve($_GET['lang']??$_POST['lang']??'ru');
$words=['en'=>['Refunds and reviews','Credits are returned to the internal wallet. PayPal payments stay unchanged.','Operation','Customer','Charged','Refunded','Remaining','Reason (at least 10 characters)','Amount in USD','I confirm the operation, amount and reason.','Credit wallet','Reconcile saved terminal evidence','Audit history','Read-only access','Action recorded','Action rejected. Check amount, reason, permission and persisted job state.','Authentication required','Access denied','Request key','Action','Date (UTC)','Manage','No charged or review operations.'], 'ru'=>['Возвраты и ручной разбор','Средства возвращаются во внутренний кошелёк. Платёж PayPal остаётся без изменений.','Операция','Клиент','Списано','Возвращено','Остаток','Причина (не менее 10 символов)','Сумма в USD','Подтверждаю операцию, сумму и причину.','Вернуть в кошелёк','Согласовать по сохранённому конечному результату','Журнал действий','Только чтение','Действие записано','Действие отклонено. Проверьте сумму, причину, права и сохранённое состояние задания.','Требуется вход','Доступ запрещён','Ключ запроса','Действие','Дата (UTC)','Открыть','Нет операций списания или ручного разбора.'], 'uk'=>['Повернення та ручний розгляд','Кошти повертаються до внутрішнього гаманця. Платіж PayPal залишається без змін.','Операція','Клієнт','Списано','Повернено','Залишок','Причина (щонайменше 10 символів)','Сума в USD','Підтверджую операцію, суму та причину.','Повернути до гаманця','Узгодити за збереженим кінцевим результатом','Журнал дій','Лише читання','Дію записано','Дію відхилено. Перевірте суму, причину, права та збережений стан завдання.','Потрібен вхід','Доступ заборонено','Ключ запиту','Дія','Дата (UTC)','Відкрити','Немає списаних операцій або ручного розгляду.']];$t=$words[$lang]??$words['ru'];
session_name('AIVISIORY_PLATFORM');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));$message='';
try{
 $identity=PlatformAuth::requireSession($_SESSION);$db=Db::connect();$q=$db->prepare('SELECT enabled,role FROM platform_administrators WHERE id=?');$q->execute([$identity['id']]);$admin=$q->fetch(PDO::FETCH_ASSOC);if(!$admin||!(bool)$admin['enabled']||$admin['role']!==$identity['role'])throw new RuntimeException('FORBIDDEN');$manage=in_array($identity['role'],['owner','operator'],true);$filters=OperatorWalletQuery::filters($_GET);
 $fragment=$_GET['operator_fragment']??null;
 if($fragment!==null&&$_SERVER['REQUEST_METHOD']!=='GET'){header('Allow: GET');http_response_code(405);exit;}
 if($fragment!==null&&!in_array($fragment,['refunds','audit'],true))throw new InvalidArgumentException('INVALID_FRAGMENT');
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!$manage)throw new RuntimeException('FORBIDDEN');Security::requireCsrf($_POST['csrf']??null);if(($_POST['confirm']??'')!=='yes')throw new InvalidArgumentException('CONFIRMATION_REQUIRED');$op=filter_var($_POST['operation_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$key=$_POST['request_key']??null;$reason=$_POST['reason']??null;if(!$op||!is_string($key)||!is_string($reason))throw new InvalidArgumentException('INVALID_ACTION');
  if(($_POST['action']??'')==='refund'){$amount=$_POST['amount']??null;if(!is_string($amount)||!preg_match('/^(0|[1-9][0-9]{0,6})(?:\.([0-9]{1,2}))?$/D',$amount,$m))throw new InvalidArgumentException('INVALID_AMOUNT');$cents=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');OperatorWalletActions::refund($db,$identity['id'],$op,$cents,$key,$reason);}
  elseif(($_POST['action']??'')==='reconcile')OperatorWalletActions::reconcile($db,$identity['id'],$op,$key,$reason);else throw new InvalidArgumentException('INVALID_ACTION');
  unset($filters['audit_through'],$filters['audit_after_id'],$filters['audit_before_id']);
  $filters['audit_page']=1;
  header('Location: /aivisiory/admin/refunds?'.http_build_query(array_merge($filters,['operation_id'=>$op,'lang'=>$lang,'saved'=>1])),true,303);exit;
 }
}catch(Throwable $e){if($e instanceof InvalidArgumentException&&$_SERVER['REQUEST_METHOD']==='GET'){http_response_code(400);exit($t[15]);}$code=$e->getMessage()==='PLATFORM_UNAUTHENTICATED'?401:Security::errorCode($e);if($code===401||$code===403){http_response_code($code);exit($code===401?$t[16]:$t[17]);}if($_SERVER['REQUEST_METHOD']==='POST'&&isset($db,$identity)){$message=$t[15];http_response_code(422);}else{http_response_code(503);exit($t[15]);}}
try{
 $filters=OperatorWalletQuery::filters($_GET);
 // Existing order links apply to both lists until an audit order is chosen.
 $filters['audit_order']??=$filters['order']??'desc';
 $selectedId=filter_var($_GET['operation_id']??$_POST['operation_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if($fragment!==null)session_write_close();
 if($fragment==='audit'&&!$selectedId)throw new InvalidArgumentException('INVALID_OPERATION');
 $selected=null;
 if($fragment!=='audit'){
  $operations=OperatorWalletQuery::operations($db,$identity['id'],$filters,$lang);
  if($operations['through'])$filters['through']=$operations['through'];
 }
 if($selectedId&&$fragment!=='refunds'){
  $selected=OperatorWalletQuery::detail($db,$identity['id'],$selectedId);
  if(!$selected&&$fragment==='audit'){http_response_code(404);exit($t[15]);}
  if($selected){
   $auditPage=OperatorWalletQuery::audit($db,$identity['id'],$selectedId,$filters,$lang);
   if($auditPage['through'])$filters['audit_through']=$auditPage['through'];
  }
 }
}catch(InvalidArgumentException $e){http_response_code(400);exit($t[15]);}
catch(Throwable $e){$code=Security::errorCode($e);http_response_code($code===403?403:503);exit($code===403?$t[17]:$t[15]);}
$ui=['en'=>['Search operation ID, customer ID or email','Search','All','Actionable','Charged','Needs review','Cancelled / released','Previous','Next','Page','Search reason, actor or action','No matching audit entries.','Operations navigation','Audit navigation','Operations','Entries'], 'ru'=>['Поиск по ID операции, ID клиента или email','Найти','Все','Требующие внимания','Списано','Ручной разбор','Отменено / освобождено','Назад','Далее','Страница','Поиск по причине, автору или действию','Записей журнала не найдено.','Страницы операций','Страницы журнала','Операции','Записи'], 'uk'=>['Пошук за ID операції, ID клієнта або email','Знайти','Усі','Потребують уваги','Списано','Ручний розгляд','Скасовано / звільнено','Назад','Далі','Сторінка','Пошук за причиною, автором або дією','Записів журналу не знайдено.','Сторінки операцій','Сторінки журналу','Операції','Записи']][$lang];
$params=$filters+['lang'=>$lang,'operation_id'=>$selectedId?:null];
$link=static fn(array $override)=>'?'.http_build_query(array_merge($params,$override));
$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$money=OperatorList::money(...);
$states=OperatorWalletQuery::labels($lang,false);
$actions=OperatorWalletQuery::labels($lang,true);
[$stateLabel,$actorLabel,$reasonLabel,$search]=match($lang){
 'ru'=>['Состояние','Сотрудник','Причина','Номер, клиент, статус или сумма'],
 'uk'=>['Стан','Працівник','Причина','Номер, клієнт, стан або сума'],
 default=>['State','Staff member','Reason','Number, customer, state or amount']
};
if(isset($operations)){
 $options=['actionable'=>$ui[3],'all'=>$ui[2],'CHARGED'=>$ui[4],'REVIEW_REQUIRED'=>$ui[5],'CANCELLED'=>$ui[6]];
 $columns=['id'=>$t[2],'state'=>$stateLabel,'customer'=>$t[3],'charged'=>$t[4],'refunded'=>$t[5],'remaining'=>$t[6],'link'=>$t[21]];
 $copy=['caption'=>$ui[14],'nav'=>$ui[12],'empty'=>$t[22],'hint'=>$search,'state'=>$stateLabel,'states'=>$options];
 $operationTable=OperatorList::render('refunds',$lang,OperatorList::walletPage($operations,$params,false),$copy,$columns,
  static function($row,$position)use($e,$money,$t,$states){
   $url='?'.http_build_query(['operation_id'=>$row['id'],'audit_page'=>1,'audit_q'=>'','audit_through'=>null,'audit_after_id'=>null,'audit_before_id'=>null]+$position);
   return '<td>#'.$e($row['id']).'</td><td>'.$e($states[$row['state']]??$row['state']).'</td><td>'.$e($row['email']??$row['user_id']).'</td>'
    .'<td>'.$money($row['charged_cents']).'</td><td>'.$money($row['refunded_cents']).'</td>'
    .'<td>'.$money((int)$row['charged_cents']-(int)$row['refunded_cents']).'</td><td><a href="'.$e($url).'">'.$e($t[21]).'</a></td>';
  },$fragment!==null);
 if($fragment==='refunds'){echo $operationTable;exit;}
}
if(isset($auditPage)){
 $columns=['id'=>'ID','date'=>$t[20],'actor'=>$actorLabel,'action'=>$t[19],'amount'=>$t[8],'reason'=>$reasonLabel];
 $copy=['caption'=>$t[12],'nav'=>$ui[13],'empty'=>$ui[11],'hint'=>$ui[10]];
 $auditTable=OperatorList::render('audit',$lang,OperatorList::walletPage($auditPage,$params,true),$copy,$columns,
  static fn($row)=>'<td>#'.$e($row['id']).'</td><td>'.$e($row['created_at']).'</td><td>'.$e($row['actor']).'</td>'
   .'<td>'.$e($actions[$row['action']]??$row['action']).'</td><td>'.$money($row['amount_cents']).'</td><td>'.$e($row['reason']).'</td>',$fragment!==null);
 if($fragment==='audit'){echo $auditTable;exit;}
}
$csrf=Security::csrfToken();
?><!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=$e($t[0])?> | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><link rel="stylesheet" href="/aivisiory/assets/css/operator-refunds.css"><link rel="icon" href="/aivisiory/assets/favicon.svg"><?=OperatorList::assets()?><script src="/aivisiory/assets/js/operator-refunds.js" defer></script><?=\AIVisiory\Platform\PlatformAuth::tabScript()?></head><body class="operator-refunds"><main><header><a class="brand" href="/aivisiory/admin?lang=<?=$e($lang)?>">AIVisiory</a><nav class="locale-switch"><?php foreach(['en'=>'EN','ru'=>'RU','uk'=>'UA'] as $l=>$label):?><a href="?<?=$e(ltrim($link(['lang'=>$l]),'?'))?>"><?=$e($label)?></a><?php endforeach;?></nav></header><h1><?=$e($t[0])?></h1><p><?=$e($t[1])?></p><?php if($message!==''||isset($_GET['saved'])):?><p role="status"><?=$e($message!==''?$message:$t[14])?></p><?php endif;?><?php if(!$manage):?><p><?=$e($t[13])?></p><?php endif;?>
<?php if(isset($_GET['through'])||isset($_GET['audit_through'])): ?>
<p><a href="<?=$e($link(['through'=>null,'after_id'=>null,'before_id'=>null,'audit_through'=>null,'audit_after_id'=>null,'audit_before_id'=>null,'page'=>1,'audit_page'=>1]))?>"><?=$e(match($lang){
 'ru'=>'Обновить списки и показать новые записи с первой страницы',
 'uk'=>'Оновити списки й показати нові записи з першої сторінки',
 default=>'Refresh lists and show new entries from page one'
})?></a></p>
<?php endif;?>
<section class="panel"><?=$operationTable?></section>
<?php if($selected):?><section class="panel"><h2><?=$e($t[2])?> #<?=$e($selected['id'])?></h2><p><?=$e($states[$selected['state']]??$selected['state'])?> · <?=$e($t[6])?>: <?=$e($money((int)$selected['charged_cents']-(int)$selected['refunded_cents']))?></p><?php if($manage&&($selected['state']==='REVIEW_REQUIRED'||($selected['state']==='CHARGED'&&(int)$selected['charged_cents']>(int)$selected['refunded_cents']))):?><form method="post" id="operator-refund-form"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="operation_id" value="<?=$e($selected['id'])?>"><input type="hidden" name="request_key" value="<?=$e(bin2hex(random_bytes(16)))?>"><input type="hidden" name="lang" value="<?=$e($lang)?>"><label><?=$e($t[7])?><textarea name="reason" required minlength="10" maxlength="1000" rows="3"></textarea></label><?php if($selected['state']==='CHARGED'):?><label><?=$e($t[8])?><input name="amount" inputmode="decimal" type="text" pattern="[0-9]+(\.[0-9]{1,2})?" required placeholder="1.25"></label><?php endif;?><label><input type="checkbox" name="confirm" value="yes" required> <?=$e($t[9])?></label><button name="action" value="<?=$selected['state']==='CHARGED'?'refund':'reconcile'?>" type="submit"><?=$e($selected['state']==='CHARGED'?$t[10]:$t[11])?></button></form><?php endif;?><h3><?=$e($t[12])?></h3><?=$auditTable?></section><?php endif;?></main></body></html>
