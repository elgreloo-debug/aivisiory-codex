<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
final class OperatorProjectView {
 public static function labels(string $lang):array {
  return match($lang){
   'ru'=>['Доступ операторов','Оператор','Разрешить просмотр','Отозвать доступ','Нет назначенных операторов','Журнал последних изменений','Изменение не сохранено. Обновите страницу и проверьте выбор.','Доступ обновлён.','Архивный проект','Доступны только назначенные активные проекты.','Подтверждаю изменение доступа'],
   'uk'=>['Доступ операторів','Оператор','Дозволити перегляд','Відкликати доступ','Немає призначених операторів','Журнал останніх змін','Зміну не збережено. Оновіть сторінку й перевірте вибір.','Доступ оновлено.','Архівний проєкт','Доступні лише призначені активні проєкти.','Підтверджую зміну доступу'],
   default=>['Operator access','Operator','Grant read access','Revoke access','No operators assigned','Recent changes','Change not saved. Reload and check the selection.','Access updated.','Archived project','Only assigned active projects are available.','Confirm access change']
  };
 }
 public static function panel(\PDO $db,int $project,string $lang,string $csrf):string {
  $q=$db->prepare('SELECT hostname,archived_at FROM projects WHERE id=?');
  $q->execute([$project]);$row=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$row)throw new \InvalidArgumentException('INVALID_PROJECT');
  $q=$db->prepare('SELECT id,actor_id,operator_id,action,occurred_at FROM operator_project_events WHERE project_id=? ORDER BY id DESC LIMIT 20');
  $q->execute([$project]);$events=$q->fetchAll(\PDO::FETCH_ASSOC);
  $revision=(int)($events[0]['id']??0);
  $q=$db->prepare('SELECT a.email FROM platform_administrators a JOIN operator_project_access m ON m.operator_id=a.id WHERE m.project_id=? ORDER BY a.email');
  $q->execute([$project]);$assigned=$q->fetchAll(\PDO::FETCH_COLUMN);
  $t=self::labels($lang);
  $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $form=static function(string $action,string $email='')use($project,$lang,$csrf,$revision,$t,$e):string{
   $add=$action==='GRANT';
   return '<form method="post" action="/aivisiory/admin/projects?lang='.$lang.'&amp;access_project='.$project.'">'
    .'<input type="hidden" name="csrf" value="'.$e($csrf).'"><input type="hidden" name="revision" value="'.$revision.'">'
    .'<input type="hidden" name="assignment" value="'.$action.'"><label>'.$t[1].' '
    .'<input name="operator_email" type="email" required maxlength="254" autocomplete="off" value="'.$e($email).'"'.($add?'':' readonly').'></label> '
    .'<label><input type="checkbox" name="confirm" value="yes" required> '.$t[10].'</label> '
    .'<button type="submit">'.$t[$add?2:3].'</button></form>';
  };
  $html='<section class="panel" id="operator-access"><h2>'.$t[0].' · '.$e($row['hostname']).' #'.$project.'</h2>';
  if(!$assigned)$html.='<p>'.$t[4].'</p>';
  foreach($assigned as $email)$html.=$form('REVOKE',$email);
  $html.=$row['archived_at']===null?$form('GRANT'):'<p>'.$t[8].'</p>';
  if($events){
   $html.='<h3>'.$t[5].'</h3><ol>';
   foreach($events as $event)$html.='<li>'.$e($event['occurred_at']).' UTC · #'.(int)$event['actor_id'].' → '.$t[1].' #'.(int)$event['operator_id'].' · '.$t[$event['action']==='GRANT'?2:3].'</li>';
   $html.='</ol>';
  }
  return $html.'</section>';
 }
}
