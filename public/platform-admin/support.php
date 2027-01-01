<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Platform/PlatformAuth.php';require_once __DIR__.'/../../src/Platform/AdminLocale.php';require_once __DIR__.'/../../src/Navigation/Breadcrumbs.php';
require_once __DIR__.'/../../src/Notifications/NotificationStore.php';
use AIVisiory\Infrastructure\Db;use AIVisiory\Navigation\Breadcrumbs;use AIVisiory\Platform\AdminLocale;use AIVisiory\Platform\PlatformAuth;use AIVisiory\Security\Security;use AIVisiory\Notifications\NotificationStore;
require_once __DIR__.'/../../src/Platform/OperatorList.php';
require_once __DIR__.'/../../src/Platform/SupportQueue.php';
use AIVisiory\Platform\{OperatorList,SupportQueue};
Security::headers();header('Cache-Control: no-store');header('Content-Type: text/html; charset=utf-8');
if(!in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
$lang=AdminLocale::resolve($_GET['lang']??$_POST['lang']??'ru');$t=AdminLocale::copy('support',$lang);
session_name('AIVISIORY_PLATFORM');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{
 $identity=PlatformAuth::requireSession($_SESSION);$db=Db::connect();$q=$db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=?');$q->execute([$identity['id']]);$admin=$q->fetch(PDO::FETCH_ASSOC);
 if(!$admin||!(bool)$admin['enabled']||$admin['role']!==$identity['role'])throw new RuntimeException('FORBIDDEN');
 if(!in_array($identity['role'],['owner','operator','auditor'],true)){http_response_code(403);exit($t['denied']);}
 require_once __DIR__.'/../../src/Platform/ArchivePage.php';
 $fragment=isset($_GET['operator_fragment']);
 if($fragment&&$_SERVER['REQUEST_METHOD']!=='GET'){header('Allow: GET');http_response_code(405);exit;}
 if($fragment&&$_GET['operator_fragment']!=='support')throw new InvalidArgumentException('INVALID_FRAGMENT');
 $filter=new SupportQueue($_GET);
 $canManage=in_array($identity['role'],['owner','operator'],true);
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!$canManage){http_response_code(403);exit($t['denied']);}
  Security::requireCsrf($_POST['csrf']??null);$ticketId=filter_var($_POST['ticket_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$action=$_POST['action']??'';if($ticketId===false)throw new InvalidArgumentException('INVALID_TICKET');
  $db->beginTransaction();try{
   $q=$db->prepare('SELECT tenant_id,user_id,status FROM support_tickets WHERE id=? FOR UPDATE');$q->execute([$ticketId]);$ticket=$q->fetch(PDO::FETCH_ASSOC);if(!$ticket)throw new RuntimeException('TICKET_NOT_FOUND');
   if($action==='reply'){$body=$_POST['message']??'';if(!is_string($body)||strlen(trim($body))<10||strlen($body)>5000||!preg_match('//u',$body))throw new InvalidArgumentException('INVALID_MESSAGE');if($ticket['status']==='closed')throw new RuntimeException('TICKET_CLOSED');$q=$db->prepare('INSERT INTO support_ticket_messages(ticket_id,tenant_id,customer_user_id,author_type,platform_admin_id,body) VALUES(?,?,?,\'platform\',?,?)');$q->execute([$ticketId,$ticket['tenant_id'],$ticket['user_id'],$identity['id'],trim($body)]);$messageId=(int)$db->lastInsertId();NotificationStore::create($db,(int)$ticket['tenant_id'],(int)$ticket['user_id'],'support_reply:'.$messageId,'support_reply',(int)$ticketId);$db->prepare('UPDATE support_tickets SET status=\'waiting_customer\',updated_at=UTC_TIMESTAMP() WHERE id=?')->execute([$ticketId]);}
   elseif($action==='status'){$status=$_POST['status']??'';if(!is_string($status)||!in_array($status,['open','in_progress','waiting_customer','resolved','closed'],true))throw new InvalidArgumentException('INVALID_STATUS');$db->prepare('UPDATE support_tickets SET status=?,updated_at=UTC_TIMESTAMP() WHERE id=?')->execute([$status,$ticketId]);}
   else throw new InvalidArgumentException('INVALID_ACTION');
   $db->commit();header('Location: /aivisiory/admin/support?'.http_build_query(['ticket_id'=>(int)$ticketId,'lang'=>$lang]+$filter->position()),true,303);exit;
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }elseif($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);header('Allow: GET, POST');exit;}
 if($fragment)session_write_close();
 $selectedId=filter_var($_GET['ticket_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $selected=null;$messages=[];
 $e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 $data=$filter->read($db,$lang);
 $data['params']+=['lang'=>$lang,'ticket_id'=>$selectedId?:null];
 $title=['ru'=>'Очередь обращений','uk'=>'Черга звернень','en'=>'Ticket queue'][$lang];
 $copy=['caption'=>$title,'nav'=>$title,'empty'=>$t['empty'],
  'hint'=>['ru'=>'Номер, тема, клиент или статус','uk'=>'Номер, тема, клієнт або статус','en'=>'Number, subject, customer or status'][$lang]];
 $queue=OperatorList::render('support',$lang,$data,$copy,array_intersect_key($t,array_flip(['id','subject','customer','status','updated'])),
  static function($ticket,$params)use($e,$t){
   $href='?'.http_build_query(['ticket_id'=>(int)$ticket['id']]+$params);
   return '<th scope="row"><a href="'.$e($href).'">#'.(int)$ticket['id'].'</a></th><td>'.$e($ticket['subject']).'</td>'
    .'<td>'.$e($ticket['email']).'</td><td>'.$e($t[$ticket['status']]??$ticket['status']).'</td><td>'.$e($ticket['updated_at']).'</td>';
  },$fragment);
 if($fragment){echo $queue;exit;}
 if($selectedId!==false&&$selectedId!==null){$q=$db->prepare('SELECT t.id,t.tenant_id,t.user_id,t.subject,t.status,t.created_at,u.email FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?');$q->execute([$selectedId]);$selected=$q->fetch(PDO::FETCH_ASSOC);if(!$selected){http_response_code(404);exit($t['not_found']);}$q=$db->prepare('SELECT m.author_type,m.body,m.created_at,pa.email AS staff_email,u.email AS customer_email FROM support_ticket_messages m LEFT JOIN platform_administrators pa ON pa.id=m.platform_admin_id LEFT JOIN users u ON u.id=m.customer_user_id WHERE m.ticket_id=? AND m.tenant_id=? AND m.customer_user_id=? ORDER BY m.id');$q->execute([$selectedId,$selected['tenant_id'],$selected['user_id']]);$messages=$q->fetchAll(PDO::FETCH_ASSOC);}
}catch(InvalidArgumentException $e){http_response_code(422);exit($t['invalid']);}catch(Throwable $e){$code=$e->getMessage()==='PLATFORM_UNAUTHENTICATED'?401:Security::errorCode($e);http_response_code($code===500?503:$code);exit(match($code){401=>$t['auth'],403=>$t['denied'],default=>$t['unavailable']});}
$csrf=Security::csrfToken();$localeTicket=isset($selectedId)&&$selectedId!==false?(int)$selectedId:null;$crumbs=Breadcrumbs::render([Breadcrumbs::home(),['label'=>$t['back'],'url'=>'/aivisiory/admin?lang='.$lang],['label'=>$t['crumb']]]);
?><!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — <?=$e($t['title'])?></title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><?=OperatorList::assets()?><?=\AIVisiory\Platform\PlatformAuth::tabScript()?></head><body><main class="shell"><?=$crumbs?><nav class="locale-switch" aria-label="<?=$e($t['switch'])?>"><a href="?<?=$e(http_build_query(array_filter(['ticket_id'=>$localeTicket,'lang'=>'en'])+$filter->position()))?>" lang="en">EN</a> · <a href="?<?=$e(http_build_query(array_filter(['ticket_id'=>$localeTicket,'lang'=>'ru'])+$filter->position()))?>" lang="ru">RU</a> · <a href="?<?=$e(http_build_query(array_filter(['ticket_id'=>$localeTicket,'lang'=>'uk'])+$filter->position()))?>" lang="uk">UA</a></nav><p><a href="/aivisiory/admin?lang=<?=$e($lang)?>">← <?=$e($t['back'])?></a></p><h1><?=$e($t['title'])?></h1><p><?=$e($t['intro'])?></p><section class="panel"><h2><?=$e($title)?></h2><?=$queue?></section><?php if($selected):?><section class="panel"><h2>#<?=(int)$selected['id']?> — <?=$e($selected['subject'])?></h2><p><?=$e($selected['email'])?> · <?=$e($t[$selected['status']]??$selected['status'])?></p><?php foreach($messages as $message):?><article><p><strong><?=$e($message['author_type']==='platform'?($message['staff_email']??$t['team']):($message['customer_email']??$t['client']))?></strong> · <?=$e($message['created_at'])?></p><p><?=nl2br($e($message['body']))?></p></article><?php endforeach;?><?php if($canManage):?><form method="post"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="lang" value="<?=$e($lang)?>"><input type="hidden" name="ticket_id" value="<?=(int)$selected['id']?>"><input type="hidden" name="action" value="reply"><label><?=$e($t['reply'])?><textarea name="message" minlength="10" maxlength="5000" required></textarea></label><button type="submit"><?=$e($t['send'])?></button></form><form method="post"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="lang" value="<?=$e($lang)?>"><input type="hidden" name="ticket_id" value="<?=(int)$selected['id']?>"><input type="hidden" name="action" value="status"><label><?=$e($t['status'])?><select name="status"><?php foreach(['open','in_progress','waiting_customer','resolved','closed'] as $key):?><option value="<?=$e($key)?>"<?=$selected['status']===$key?' selected':''?>><?=$e($t[$key])?></option><?php endforeach;?></select></label><button type="submit"><?=$e($t['save_status'])?></button></form><?php else:?><p><?=$e($t['auditor'])?></p><?php endif;?></section><?php endif;?></main></body></html>
