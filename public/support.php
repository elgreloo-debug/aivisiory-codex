<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;
Security::headers();header('Cache-Control: no-store');header('Content-Type: text/html; charset=utf-8');
if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$copy=[
 'en'=>['title'=>'Support','intro'=>'Send a private request to the AIVisiory team. Replies appear in this inbox.','subject'=>'Subject','message'=>'Message','send'=>'Create request','reply'=>'Reply','open'=>'Open request','list'=>'Your requests','status'=>'Status','created'=>'Created','back'=>'Dashboard','empty'=>'You have no support requests.','bad'=>'Check the subject and message, then try again.','unavailable'=>'Support is temporarily unavailable.','csrf'=>'This request could not be completed.','states'=>['open'=>'Open','in_progress'=>'In progress','waiting_customer'=>'Waiting for you','resolved'=>'Resolved','closed'=>'Closed']],
 'ru'=>['title'=>'Поддержка','intro'=>'Отправьте обращение команде AIVisiory. Ответ появится в этом кабинете.','subject'=>'Тема','message'=>'Сообщение','send'=>'Создать обращение','reply'=>'Ответить','open'=>'Открытое обращение','list'=>'Ваши обращения','status'=>'Статус','created'=>'Создано','back'=>'Личный кабинет','empty'=>'Обращений пока нет.','bad'=>'Проверьте тему и текст сообщения.','unavailable'=>'Поддержка временно недоступна.','csrf'=>'Не удалось выполнить запрос.','states'=>['open'=>'Открыто','in_progress'=>'В работе','waiting_customer'=>'Ожидает вас','resolved'=>'Решено','closed'=>'Закрыто']],
 'uk'=>['title'=>'Підтримка','intro'=>'Надішліть звернення команді AIVisiory. Відповідь з’явиться у цьому кабінеті.','subject'=>'Тема','message'=>'Повідомлення','send'=>'Створити звернення','reply'=>'Відповісти','open'=>'Відкрите звернення','list'=>'Ваші звернення','status'=>'Статус','created'=>'Створено','back'=>'Кабінет','empty'=>'Звернень поки немає.','bad'=>'Перевірте тему та текст повідомлення.','unavailable'=>'Підтримка тимчасово недоступна.','csrf'=>'Не вдалося виконати запит.','states'=>['open'=>'Відкрито','in_progress'=>'У роботі','waiting_customer'=>'Очікує на вас','resolved'=>'Вирішено','closed'=>'Закрито']],
];
$requestedLang=$_POST['lang']??$_GET['lang']??$_SESSION['locale']??'en';
if($requestedLang==='ua')$requestedLang='uk';
$validLang=is_string($requestedLang)&&isset($copy[$requestedLang]);
$lang=$validLang?$requestedLang:'en';
$t=$copy[$lang];
[$notFound,$closed,$supportLabel,$customerLabel]=match($lang){
 'ru'=>['Обращение не найдено.','Обращение закрыто. Создайте новое обращение.','Поддержка AIVisiory','Вы'],
 'uk'=>['Звернення не знайдено.','Звернення закрито. Створіть нове звернення.','Підтримка AIVisiory','Ви'],
 default=>['Request not found','This request is closed. Create a new request.','AIVisiory Support','You'],
};
// HTML minlength and maxlength count UTF-16 units. Forms submit line breaks as CRLF.
$validateText=static function(mixed $value,int $min,int $max):string {
 if(!is_string($value)||strlen($value)>4*$max||!mb_check_encoding($value,'UTF-8'))
     throw new InvalidArgumentException('INVALID_TEXT');
 $text=trim(str_replace(["\r\n","\r"],"\n",$value));
 $units=intdiv(strlen(mb_convert_encoding($text,'UTF-16LE','UTF-8')),2);
 if($units<$min||$units>$max)throw new InvalidArgumentException('INVALID_TEXT');
 return $text;
};
$accessError=match($lang){
 'ru'=>['Войдите, чтобы открыть поддержку.','Запрос отклонён.'],
 'uk'=>['Увійдіть, щоб відкрити підтримку.','Запит відхилено.'],
 default=>['Sign in required.','Request rejected.'],
};
try{
 $db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);
 if(!$validLang)throw new InvalidArgumentException('INVALID_LOCALE');
 if($_SERVER['REQUEST_METHOD']==='POST'){
  Security::requireCsrf($_POST['csrf']??null);$action=$_POST['action']??'';$body=$_POST['message']??'';
  $body=$validateText($body,10,5000);
  $db->beginTransaction();
  try{
   $member=$db->prepare('SELECT user_id FROM tenant_memberships WHERE tenant_id=? AND user_id=? AND revoked_at IS NULL FOR UPDATE');$member->execute([$identity['tenant_id'],$identity['user_id']]);if(!$member->fetchColumn())throw new RuntimeException('FORBIDDEN');
   if($action==='open'){
    $subject=$validateText($_POST['subject']??'',3,160);
    $q=$db->prepare('INSERT INTO support_tickets(tenant_id,user_id,subject,status) VALUES(?,?,?,\'open\')');$q->execute([$identity['tenant_id'],$identity['user_id'],$subject]);$ticket=(int)$db->lastInsertId();
    $q=$db->prepare('INSERT INTO support_ticket_messages(ticket_id,tenant_id,customer_user_id,author_type,body) VALUES(?,?,?,\'customer\',?)');$q->execute([$ticket,$identity['tenant_id'],$identity['user_id'],$body]);
   }elseif($action==='reply'){
    $ticketId=filter_var($_POST['ticket_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($ticketId===false)throw new InvalidArgumentException('INVALID_TICKET');
    $q=$db->prepare('SELECT status FROM support_tickets WHERE id=? AND tenant_id=? AND user_id=? FOR UPDATE');$q->execute([$ticketId,$identity['tenant_id'],$identity['user_id']]);$state=$q->fetchColumn();if($state===false)throw new RuntimeException('TICKET_NOT_FOUND');
    if($state==='closed')throw new RuntimeException('TICKET_CLOSED');
    $q=$db->prepare('INSERT INTO support_ticket_messages(ticket_id,tenant_id,customer_user_id,author_type,body) VALUES(?,?,?,\'customer\',?)');$q->execute([$ticketId,$identity['tenant_id'],$identity['user_id'],$body]);$db->prepare('UPDATE support_tickets SET status=\'open\',updated_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND user_id=?')->execute([$ticketId,$identity['tenant_id'],$identity['user_id']]);$ticket=(int)$ticketId;
   }else throw new InvalidArgumentException('INVALID_ACTION');
   $db->commit();header('Location: /aivisiory/dashboard/support?'.http_build_query(['lang'=>$lang,'ticket_id'=>$ticket]),true,303);exit;
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }elseif($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);header('Allow: GET, POST');exit;}
 $q=$db->prepare('SELECT id,subject,status,created_at,updated_at FROM support_tickets WHERE tenant_id=? AND user_id=? ORDER BY updated_at DESC,id DESC LIMIT 50');$q->execute([$identity['tenant_id'],$identity['user_id']]);$tickets=$q->fetchAll(PDO::FETCH_ASSOC);
 $selectedId=filter_var($_GET['ticket_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$selected=null;$messages=[];
 if($selectedId!==false&&$selectedId!==null){$q=$db->prepare('SELECT id,subject,status,created_at FROM support_tickets WHERE id=? AND tenant_id=? AND user_id=?');$q->execute([$selectedId,$identity['tenant_id'],$identity['user_id']]);$selected=$q->fetch(PDO::FETCH_ASSOC);if(!$selected){http_response_code(404);exit($notFound);}$q=$db->prepare('SELECT author_type,body,created_at FROM support_ticket_messages WHERE ticket_id=? AND tenant_id=? AND customer_user_id=? ORDER BY id ASC');$q->execute([$selectedId,$identity['tenant_id'],$identity['user_id']]);$messages=$q->fetchAll(PDO::FETCH_ASSOC);}
}catch(InvalidArgumentException $e){http_response_code(422);exit(isset($t)?htmlspecialchars($t['bad'],ENT_QUOTES,'UTF-8'):'Invalid request');}catch(Throwable $e){
 if($e->getMessage()==='TICKET_NOT_FOUND'){http_response_code(404);exit($notFound);}
 if($e->getMessage()==='TICKET_CLOSED'){http_response_code(409);exit($closed);}
 $code=Security::errorCode($e);http_response_code($code===500?503:$code);exit($code===401?$accessError[0]:($code===403?$accessError[1]:$t['unavailable']));}
$e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$csrf=Security::csrfToken();$statusText=static fn(string $s):string=>$t['states'][$s]??$s;
?><!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=$e($t['title'])?> | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head><body><main class="shell"><p><a href="/aivisiory/dashboard?lang=<?=$e($lang)?>">← <?=$e($t['back'])?></a></p><h1><?=$e($t['title'])?></h1><p><?=$e($t['intro'])?></p><section class="panel"><h2><?=$e($t['list'])?></h2><?php if(!$tickets):?><p><?=$e($t['empty'])?></p><?php else:?><ul><?php foreach($tickets as $ticket):?><li><a href="?lang=<?=$e($lang)?>&amp;ticket_id=<?=(int)$ticket['id']?>">#<?=(int)$ticket['id']?> — <?=$e($ticket['subject'])?></a> · <?=$e($statusText((string)$ticket['status']))?> · <?=$e($ticket['updated_at'])?></li><?php endforeach;?></ul><?php endif;?></section><?php if($selected):?><section class="panel"><h2><?=$e($t['open'])?> #<?=(int)$selected['id']?> — <?=$e($selected['subject'])?></h2><p><?=$e($t['status'])?>: <?=$e($statusText((string)$selected['status']))?></p><?php foreach($messages as $message):?><article><p><strong><?=$e($message['author_type']==='platform'?$supportLabel:$customerLabel)?></strong> · <?=$e($message['created_at'])?></p><p><?=nl2br($e($message['body']))?></p></article><?php endforeach;?><?php if($selected['status']!=='closed'):?><form method="post"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="action" value="reply"><input type="hidden" name="lang" value="<?=$e($lang)?>"><input type="hidden" name="ticket_id" value="<?=(int)$selected['id']?>"><label><?=$e($t['message'])?><textarea name="message" minlength="10" maxlength="5000" required></textarea></label><button type="submit"><?=$e($t['reply'])?></button></form><?php endif;?></section><?php endif;?><section class="panel"><h2><?=$e($t['send'])?></h2><form method="post"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="action" value="open"><input type="hidden" name="lang" value="<?=$e($lang)?>"><label><?=$e($t['subject'])?><input name="subject" minlength="3" maxlength="160" required></label><label><?=$e($t['message'])?><textarea name="message" minlength="10" maxlength="5000" required></textarea></label><button type="submit"><?=$e($t['send'])?></button></form></section></main></body></html>
