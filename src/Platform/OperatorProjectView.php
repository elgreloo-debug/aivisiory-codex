<?php
declare(strict_types=1);
namespace AIVisiory\Platform;
require_once __DIR__.'/OperationsGrid.php';
final class OperatorProjectView {
 public static function labels(string $lang):array {
  return match($lang){
   'ru'=>['Доступ операторов','Оператор','Разрешить просмотр','Отозвать доступ','Нет назначенных операторов','Журнал последних изменений','Изменение не сохранено. Обновите страницу и проверьте выбор.','Доступ обновлён.','Архивный проект','Доступны только назначенные активные проекты.','Подтверждаю изменение доступа'],
   'uk'=>['Доступ операторів','Оператор','Дозволити перегляд','Відкликати доступ','Немає призначених операторів','Журнал останніх змін','Зміну не збережено. Оновіть сторінку й перевірте вибір.','Доступ оновлено.','Архівний проєкт','Доступні лише призначені активні проєкти.','Підтверджую зміну доступу'],
   default=>['Operator access','Operator','Grant read access','Revoke access','No operators assigned','Recent changes','Change not saved. Reload and check the selection.','Access updated.','Archived project','Only assigned active projects are available.','Confirm access change']
  };
 }
 public static function panel(\PDO $db,int $project,string $lang,string $csrf,array $input=[],array $base=[]):string {
  $fragment=OperationsGrid::fragment($input);
  if($fragment!==null&&!in_array($fragment,['assigned','changes'],true))
   throw new \InvalidArgumentException('INVALID_OPERATIONS_SECTION');
  $q=$db->prepare('SELECT p.hostname,p.archived_at,p.tenant_id,
    (SELECT COALESCE(MAX(e.id),0) FROM operator_project_events e WHERE e.project_id=p.id AND e.tenant_id=p.tenant_id) AS revision
    FROM projects p WHERE p.id=?');
  $q->execute([$project]);$row=$q->fetch(\PDO::FETCH_ASSOC);
  if(!$row)throw new \InvalidArgumentException('INVALID_PROJECT');
  $revision=(int)$row['revision'];
  if($fragment!==null&&isset($input['ops_revision'])&&$input['ops_revision']!==(string)$revision)
   throw new \RuntimeException('STALE_ASSIGNMENT');
  $base=['lang'=>$lang,'access_project'=>$project,'ops_revision'=>$revision]+$base;
  $scope=[$project,(int)$row['tenant_id']];
  $t=self::labels($lang);
  [$id,$emailTitle,$when,$actor,$actionTitle,$empty]=match($lang){
   'ru'=>['ID','Электронная почта','Время (UTC)','Автор','Действие','Нет изменений'],
   'uk'=>['ID','Електронна пошта','Час (UTC)','Автор','Дія','Немає змін'],
   default=>['ID','Email','Time (UTC)','Changed by','Action','No changes']
  };
  $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $form=static function(string $action,string $email='')use($project,$lang,$csrf,$revision,$t,$e):string{
   $add=$action==='GRANT';
   return '<form method="post" action="?lang='.$lang.'&amp;access_project='.$project.'">'
    .'<input type="hidden" name="csrf" value="'.$e($csrf).'"><input type="hidden" name="revision" value="'.$revision.'">'
    .'<input type="hidden" name="assignment" value="'.$action.'"><label>'.$t[1].' '
    .'<input name="operator_email" type="email" required maxlength="254" autocomplete="off" value="'.$e($email).'"'.($add?'':' readonly').'></label> '
    .'<label><input type="checkbox" name="confirm" value="yes" required> '.$t[10].'</label> '
    .'<button type="submit">'.$t[$add?2:3].'</button></form>';
  };
  $html='<section class="panel" id="operator-access"><h2>'.$t[0].' · '.$e($row['hostname']).' #'.$project.'</h2>';
  if($fragment!=='changes'){
   $section=OperationsGrid::section($db,$input,$lang,'assigned',
    'SELECT a.id AS operator_id,a.email FROM platform_administrators a JOIN operator_project_access m ON m.operator_id=a.id
      WHERE m.project_id=? AND m.tenant_id=?',$scope,['operator_id','email'],'email,operator_id','asc',[],20);
   $rows='';
   foreach($section['rows'] as $record)$rows.='<tr><td>'.(int)$record['operator_id'].'</td><td>'.$form('REVOKE',$record['email']).'</td></tr>';
   $table=$section['grid']->liveTable($base,$section['total'],$t[0],['operator_id'=>$id,'email'=>$emailTitle],$rows,$t[4],$emailTitle);
   if($fragment)return $table;
   $html.=($row['archived_at']===null?$form('GRANT'):'<p>'.$t[8].'</p>').$table;
  }
  $actions=['GRANT'=>$t[2],'REVOKE'=>$t[3]];
  $section=OperationsGrid::section($db,$input,$lang,'changes',
   'SELECT id,actor_id,operator_id,action,occurred_at FROM operator_project_events WHERE project_id=? AND tenant_id=?',
   $scope,['id','actor_id','operator_id','action','occurred_at'],'id','desc',['action'=>$actions],20);
  $rows='';
  foreach($section['rows'] as $event){
   $rows.='<tr><td>'.(int)$event['id'].'</td><td>'.(int)$event['actor_id'].'</td><td>'.(int)$event['operator_id'].
    '</td><td>'.$e($actions[$event['action']]).'</td><td>'.$e($event['occurred_at']).'</td></tr>';
  }
  $table=$section['grid']->liveTable($base,$section['total'],$t[5],
   ['id'=>$id,'actor_id'=>$actor,'operator_id'=>$t[1],'action'=>$actionTitle,'occurred_at'=>$when],$rows,$empty,$t[5]);
  if($fragment)return $table;
  return $html.'<h3>'.$t[5].'</h3>'.$table.'</section>';
 }
}
