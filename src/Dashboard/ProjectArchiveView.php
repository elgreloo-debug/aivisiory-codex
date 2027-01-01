<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
use AIVisiory\Ui\Grid;

final class ProjectArchiveView {
 public static function locale(mixed $value):string {
  return $value==='ua'?'uk':(is_string($value)&&in_array($value,['en','ru','uk'],true)?$value:'ru');
 }
 public static function words(string $locale):array {
  return [
   'en'=>['title'=>'Archived projects','back'=>'Dashboard','description'=>'Archived projects are excluded from working lists. Reports, evidence and financial records are retained.','empty'=>'No archived projects.','site'=>'Website','at'=>'Archived at (UTC)','action'=>'Action','restore'=>'Restore','confirm'=>'Restore this project to working lists?','denied'=>'Access denied.','invalid'=>'Invalid project.','archive_error'=>'Unable to archive the project.','restore_error'=>'Unable to restore the project.','archived'=>'Project archived. Historical records were preserved.','restored'=>'Project restored.','limit'=>'Showing up to 50 most recently archived projects.'],
   'ru'=>['title'=>'Архив проектов','back'=>'Личный кабинет','description'=>'Архивные проекты исключены из рабочих списков. Отчёты, доказательства и финансовые записи сохранены.','empty'=>'Архивных проектов пока нет.','site'=>'Сайт','at'=>'Дата архивации (UTC)','action'=>'Действие','restore'=>'Восстановить','confirm'=>'Вернуть проект в рабочие списки?','denied'=>'Доступ запрещён.','invalid'=>'Некорректный проект.','archive_error'=>'Не удалось архивировать проект.','restore_error'=>'Не удалось восстановить проект.','archived'=>'Проект архивирован. История сохранена.','restored'=>'Проект восстановлен.','limit'=>'Показано до 50 последних архивных проектов.'],
   'uk'=>['title'=>'Архів проєктів','back'=>'Особистий кабінет','description'=>'Архівні проєкти виключені з робочих списків. Звіти, докази та фінансові записи збережені.','empty'=>'Архівних проєктів поки немає.','site'=>'Сайт','at'=>'Дата архівації (UTC)','action'=>'Дія','restore'=>'Відновити','confirm'=>'Повернути проєкт до робочих списків?','denied'=>'Доступ заборонено.','invalid'=>'Некоректний проєкт.','archive_error'=>'Не вдалося архівувати проєкт.','restore_error'=>'Не вдалося відновити проєкт.','archived'=>'Проєкт архівовано. Історію збережено.','restored'=>'Проєкт відновлено.','limit'=>'Показано до 50 останніх архівних проєктів.'],
  ][self::locale($locale)];
 }
 public static function render(array $rows,string $csrf,string $locale,string $tools='',?Grid $grid=null):string {
  $locale=self::locale($locale);$d=self::words($locale);$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $body='';
   foreach($rows as $row){$id=(int)$row['id'];$body.='<tr><th scope="row">'.$e($row['hostname']).'</th><td>'.$e($row['archived_at']).'</td><td><form method="post" action="/aivisiory/project-restore" data-project-confirm="'.$e($d['confirm']).'"><input type="hidden" name="csrf" value="'.$e($csrf).'"><input type="hidden" name="project_id" value="'.$id.'"><input type="hidden" name="lang" value="'.$locale.'"><button type="submit">'.$e($d['restore']).'</button></form> <a href="'.$e('/aivisiory/project-history?'.http_build_query(['project_id'=>$id,'lang'=>$locale])).'">'.$e(['en'=>'History','ru'=>'История','uk'=>'Історія'][$locale]).'</a> <a href="'.$e('/aivisiory/project-delete?'.http_build_query(['project_id'=>$id,'lang'=>$locale])).'">'.$e(['en'=>'Removal preview','ru'=>'План удаления','uk'=>'План видалення'][$locale]).'</a></td></tr>';}
  if ($grid) {
   $hint=match($locale){'ru'=>'Сайт или дата архивации','uk'=>'Сайт або дата архівації',default=>'Website or archive date'};
   $body=$grid->liveTable(['lang'=>$locale],(int)($rows[0]['total']??0),$d['title'],
    ['host'=>$d['site'],'date'=>$d['at'],'actions'=>$d['action']],$body,$d['empty'],$hint);
   if($grid->fragment)return $body;
  } else {
   $body=$rows===[]?'<p>'.$e($d['empty']).'</p>':$tools.'<div class="table-scroll"><table><caption>'.$e($d['title']).'</caption><thead><tr><th scope="col">'.$e($d['site']).'</th><th scope="col">'.$e($d['at']).'</th><th scope="col">'.$e($d['action']).'</th></tr></thead><tbody>'.$body.'</tbody></table></div>';
  }
  $switch='';foreach(['en'=>'English','ru'=>'Русский','uk'=>'Українська'] as $lang=>$label){
   $switch.='<a href="/aivisiory/project-archives?lang='.$lang.'" lang="'.$lang.'"'.($lang===$locale?' aria-current="page"':'').'>'.$e($label).'</a> ';
  }
  $languageLabel=['en'=>'Language','ru'=>'Язык','uk'=>'Мова'][$locale];
  return '<!doctype html><html lang="'.$locale.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$e($d['title']).' | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><script src="/aivisiory/assets/js/project-lifecycle.js" defer></script><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script><link rel="stylesheet" href="/aivisiory/assets/css/grid.css"></head><body><main class="shell"><nav aria-label="'.$e($languageLabel).'">'.$switch.'</nav><p><a href="/aivisiory/dashboard?lang='.$locale.'">'.$e($d['back']).'</a></p><h1>'.$e($d['title']).'</h1><p>'.$e($d['description']).'</p>'.$body.'</main></body></html>';
 }
}
