<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
use AIVisiory\Ui\Grid;
require_once __DIR__.'/ProjectArchiveView.php';
final class ProjectHistoryView {
 public static function words(string $lang):array{return [
  'en'=>['title'=>'Project lifecycle history','empty'=>'No recorded archive or restore events.','action'=>'Action','actor'=>'User ID','before'=>'Archived before (UTC)','after'=>'Archived after (UTC)','at'=>'Recorded at (UTC)','ARCHIVED'=>'Archived','RESTORED'=>'Restored','next'=>'Earlier events','note'=>'Archive and restore transitions only. These records do not certify deletion or retention compliance.'],
  'ru'=>['title'=>'История состояния проекта','empty'=>'Событий архивации и восстановления пока нет.','action'=>'Действие','actor'=>'ID пользователя','before'=>'Архивирован до действия (UTC)','after'=>'Архивирован после действия (UTC)','at'=>'Дата события (UTC)','ARCHIVED'=>'Архивация','RESTORED'=>'Восстановление','next'=>'Более ранние события','note'=>'Только переходы архивации и восстановления. Этот журнал не подтверждает удаление данных или соблюдение сроков хранения.'],
  'uk'=>['title'=>'Історія стану проєкту','empty'=>'Подій архівації та відновлення поки немає.','action'=>'Дія','actor'=>'ID користувача','before'=>'Архівовано до дії (UTC)','after'=>'Архівовано після дії (UTC)','at'=>'Дата події (UTC)','ARCHIVED'=>'Архівація','RESTORED'=>'Відновлення','next'=>'Раніші події','note'=>'Лише переходи архівації та відновлення. Цей журнал не підтверджує видалення даних або дотримання строків зберігання.'],
 ][ProjectArchiveView::locale($lang)];}
 public static function render(array $events,int $project,string $lang,bool $hasMore=false,string $tools='',?Grid $grid=null,int $cursor=PHP_INT_MAX):string {
  $lang=ProjectArchiveView::locale($lang);$d=self::words($lang);$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$back=ProjectArchiveView::words($lang)['back'];
  $body='';
   foreach($events as $row){$body.='<tr><th scope="row">'.$e($d[$row['event_type']]??$row['event_type']).'</th><td>'.$e($row['actor_user_id']).'</td><td>'.$e($row['before_archived_at']??'—').'</td><td>'.$e($row['after_archived_at']??'—').'</td><td>'.$e($row['recorded_at']).'</td></tr>';}
  $headings=[];
  foreach(['action','actor','before','after','at'] as $key)$headings[$key]=$d[$key];
  if($grid) {
   $base=['lang'=>$lang,'project_id'=>$project];
   if($cursor!==PHP_INT_MAX)$base['before_id']=$cursor;
   $hint=match($lang){'ru'=>'Действие, ID пользователя или дата','uk'=>'Дія, ID користувача або дата',default=>'Action, user ID or date'};
   $body=$grid->liveTable($base,(int)($events[0]['total']??0),$d['title'].' #'.$project,$headings,$body,$d['empty'],$hint);
   if($grid->fragment)return $body;
  } elseif(!$events) {
   $body='<p>'.$e($d['empty']).'</p>';
  } else {
   $headers='';foreach($headings as $label)$headers.='<th scope="col">'.$e($label).'</th>';
   $body=$tools.'<div class="table-scroll" tabindex="0"><table><caption>'.$e($d['title']).' #'.$project.'</caption><thead><tr>'.$headers.'</tr></thead><tbody>'.$body.'</tbody></table></div>';
   if($hasMore){$cursor=(int)$events[count($events)-1]['id'];$body.='<a href="'.$e('/aivisiory/project-history?'.http_build_query(['project_id'=>$project,'lang'=>$lang,'before_id'=>$cursor])).'">'.$e($d['next']).'</a>';}
  }
  return '<!doctype html><html lang="'.$lang.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$e($d['title']).' | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script><link rel="stylesheet" href="/aivisiory/assets/css/grid.css"></head><body><main class="shell"><a href="/aivisiory/dashboard?lang='.$lang.'">'.$e($back).'</a><h1>'.$e($d['title']).' #'.$project.'</h1><p>'.$e($d['note']).'</p>'.$body.'</main></body></html>';
 }
}
