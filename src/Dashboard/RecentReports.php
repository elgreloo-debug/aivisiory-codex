<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
require_once __DIR__.'/../Seo/ReportListText.php';
require_once __DIR__.'/../Ui/CheckScore.php';
use AIVisiory\Ui\CheckScore;
final class RecentReports {
 private static function queryParts(int $tenant,int $user,int $project,string $urlFilter,string $status,string $from,string $to):array {
  if(min($tenant,$user,$project)<1)throw new \InvalidArgumentException('INVALID_SCOPE');
  $urlFilter=trim($urlFilter);if(!mb_check_encoding($urlFilter,'UTF-8')||mb_strlen($urlFilter,'UTF-8')>200)throw new \InvalidArgumentException('FILTER_TOO_LONG');
  if(!in_array($status,['all','issues','passed'],true))throw new \InvalidArgumentException('INVALID_FILTER');
  foreach([$from,$to] as $date){if($date!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)||!self::validDate($date)))throw new \InvalidArgumentException('INVALID_DATE');}
  if($from!==''&&$to!==''&&$from>$to)throw new \InvalidArgumentException('INVALID_DATE_RANGE');
  $where='FROM seo_page_checks c INNER JOIN projects p ON p.id=c.project_id AND p.tenant_id=c.tenant_id AND p.archived_at IS NULL INNER JOIN project_urls pu ON pu.id=c.url_id AND pu.project_id=c.project_id AND pu.tenant_id=c.tenant_id INNER JOIN project_memberships pm ON pm.project_id=c.project_id AND pm.tenant_id=c.tenant_id AND pm.user_id=:u AND pm.revoked_at IS NULL INNER JOIN tenant_memberships tm ON tm.tenant_id=c.tenant_id AND tm.user_id=:u2 AND tm.revoked_at IS NULL WHERE c.tenant_id=:t AND c.project_id=:p';
  $params=['u'=>$user,'u2'=>$user,'t'=>$tenant,'p'=>$project];
  if($urlFilter!==''){$where.=" AND pu.url LIKE :url ESCAPE '!'";$params['url']='%'.str_replace(['!','%','_'],['!!','!%','!_'],$urlFilter).'%';}
  if($status==='issues')$where.=' AND c.issues > 0';
  if($status==='passed')$where.=' AND c.issues = 0 AND c.passed > 0';
  if($from!==''){$where.=' AND c.checked_at >= :from_date';$params['from_date']=$from.' 00:00:00';}
  if($to!==''&&$to!=='9999-12-31'){$where.=' AND c.checked_at < :to_date';$params['to_date']=(new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d').' 00:00:00';}
  return [$where,$params];
 }
 private static function validDate(string $date):bool {$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);return $date>='1000-01-01'&&$d!==false&&$d->format('Y-m-d')===$date;}
 public static function pageForProject(\PDO $db,int $tenant,int $user,int $project,int $page=1,int $perPage=20,string $urlFilter='',string $status='all',string $from='',string $to='',string $sort='newest',int $blocks=1):array {
  $page=max(1,min(100000,$page));$perPage=max(1,min(100,$perPage));
  [$where,$params]=self::queryParts($tenant,$user,$project,$urlFilter,$status,$from,$to);
  $count=$db->prepare('SELECT COUNT(*) '.$where);$count->execute($params);$total=max(0,(int)$count->fetchColumn());
  $pages=max(1,(int)ceil($total/$perPage));$page=min($page,$pages);
  $order=self::sortSql($sort);
  // MySQL can copy the entire JSON document into filesort even for a scalar CASE.
  // Correlate one exact snapshot by primary key. Only the score enters the sorted result.
  $score='(SELECT '.str_replace('c.report_json','payload.report_json',CheckScore::VALUE).'
      FROM seo_page_checks payload WHERE payload.id=c.id AND payload.tenant_id=c.tenant_id
       AND payload.project_id=c.project_id AND payload.url_id=c.url_id)';
  $sql='SELECT c.id AS check_id,c.url_id,c.checked_at,c.issues,c.passed,pu.url,'.$score.' AS check_score, (SELECT COUNT(*) FROM seo_action_progress ap WHERE ap.tenant_id=c.tenant_id AND ap.project_id=c.project_id AND ap.url_id=c.url_id AND ap.user_id=:progress_user AND ap.status=\'DONE\') AS marked_done, (SELECT COUNT(*) FROM seo_action_progress ap WHERE ap.tenant_id=c.tenant_id AND ap.project_id=c.project_id AND ap.url_id=c.url_id AND ap.user_id=:progress_user2 AND ap.status=\'IN_PROGRESS\') AS in_progress '.$where.' ORDER BY '.$order.' LIMIT '.($perPage*max(1,min(5,$blocks))).' OFFSET '.(($page-1)*$perPage);
  $params['progress_user']=$user;$params['progress_user2']=$user;$q=$db->prepare($sql);$q->execute($params);
  return ['rows'=>$q->fetchAll(\PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>$pages];
 }
 public static function sortSql(string $sort):string {
  return match($sort){
   'score'=>'check_score IS NULL,check_score DESC,c.id DESC','low_score'=>'check_score IS NULL,check_score ASC,c.id DESC',
   'url'=>'pu.url ASC,c.id DESC','url_desc'=>'pu.url DESC,c.id DESC',
   'least_done'=>'marked_done ASC,c.id DESC','least_progress'=>'in_progress ASC,c.id DESC',
   'done'=>'marked_done DESC,c.id DESC','progress'=>'in_progress DESC,c.id DESC','fewest_passed'=>'c.passed ASC,c.id DESC','passed'=>'c.passed DESC,c.id DESC','oldest'=>'c.checked_at ASC,c.id ASC','most_issues'=>'c.issues DESC,c.id DESC','fewest_issues'=>'c.issues ASC,c.id DESC',default=>'c.checked_at DESC,c.id DESC'};
 }
 public static function render(array $reports,int $project,string $lang,string $urlFilter="",string $status="all",int $total=0,int $page=1,int $pages=1,string $from="",string $to="",string $sort='newest',array $serviceQuery=[],int $blocks=1):string {
  $lang=$lang==='ua'?'uk':(in_array($lang,['ru','uk','en'],true)?$lang:'ru');
  $d=['ru'=>['status'=>'Статус','pagination'=>'Страницы отчётов','title'=>'Последние анализы выбранного проекта','empty'=>'Пока нет сохранённых анализов.','open'=>'Результаты и рекомендации','all'=>'Все отчёты','issues'=>'Проблемы','passed'=>'Пройдено','filter'=>'Фильтр URL','apply'=>'Применить','any'=>'Все','with_issues'=>'С проблемами','without_issues'=>'Без проблем','date_from'=>'С даты','date_to'=>'По дату','total'=>'Всего','previous'=>'Назад','next'=>'Далее','sort'=>'Сортировка','newest'=>'Сначала новые','oldest'=>'Сначала старые','most_issues'=>'Больше проблем','fewest_issues'=>'Меньше проблем','checked'=>'Дата проверки','done'=>'Отмечено выполненным','progress'=>'В работе'], 'uk'=>['status'=>'Стан','pagination'=>'Сторінки звітів','title'=>'Останні аналізи вибраного проєкту','empty'=>'Збережених аналізів поки немає.','open'=>'Результати та рекомендації','all'=>'Усі звіти','issues'=>'Проблеми','passed'=>'Пройдено','filter'=>'Фільтр URL','apply'=>'Застосувати','any'=>'Усі','with_issues'=>'З проблемами','without_issues'=>'Без проблем','date_from'=>'Від дати','date_to'=>'До дати','total'=>'Усього','previous'=>'Назад','next'=>'Далі','sort'=>'Сортування','newest'=>'Спочатку нові','oldest'=>'Спочатку старі','most_issues'=>'Більше проблем','fewest_issues'=>'Менше проблем','checked'=>'Дата перевірки','done'=>'Позначено виконаним','progress'=>'У роботі'], 'en'=>['status'=>'Status','pagination'=>'Report pagination','title'=>'Recent analyses for selected project','empty'=>'No saved analyses yet.','open'=>'Results and recommendations','all'=>'All reports','issues'=>'Issues','passed'=>'Passed','filter'=>'Filter URL','apply'=>'Apply','any'=>'All','with_issues'=>'With issues','without_issues'=>'No issues','date_from'=>'From','date_to'=>'To','total'=>'Total','previous'=>'Previous','next'=>'Next','sort'=>'Sort','newest'=>'Newest first','oldest'=>'Oldest first','most_issues'=>'Most issues','fewest_issues'=>'Fewest issues','checked'=>'Checked at','done'=>'Marked done','progress'=>'In progress']][$lang];
  $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $d+=['score'=>'HTML ↓','low_score'=>'HTML ↑','url'=>'URL ↑','url_desc'=>'URL ↓','done_sort'=>$d['done'].' ↓'];
  foreach(['passed'=>'fewest_passed','progress'=>'least_progress','done'=>'least_done'] as $key=>$ascending)
   $d[$ascending]=$d[$key].' ↑';
  $html='<section id="recent-reports" class="panel" tabindex="-1"><h2>'.$e($d['title']).'</h2>';
  if($project<1)return $html.'<p>'.$e($d['empty']).'</p></section>';
  $hidden='';
  foreach($serviceQuery as $key=>$value)$hidden.='<input type="hidden" name="keep_'.$e($key).'" value="'.$e($value).'">';
  if($project>0){$html.='<form method="get" action="/aivisiory/dashboard#recent-reports">'.$hidden.'<input type="hidden" name="project_id" value="'.$project.'"><input type="hidden" name="lang" value="'.$e($lang).'"><label>'.$e($d['filter']).' <input type="search" name="report_url" maxlength="200" value="'.$e($urlFilter).'"></label><label>'.$e($d['status']).' <select name="report_status">';foreach(['all'=>'any','issues'=>'with_issues','passed'=>'without_issues'] as $value=>$label){$html.='<option value="'.$value.'"'.($status===$value?' selected':'').'>'.$e($d[$label]).'</option>';} $html.='</select></label><label>'.$e($d['sort']).' <select name="report_sort">';foreach(['newest','oldest','most_issues','fewest_issues','url','url_desc','score','low_score','passed','fewest_passed','progress','least_progress','done','least_done'] as $key){$html.='<option value="'.$key.'"'.($sort===$key?' selected':'').'>'.$e($d[$key]).'</option>';}$html.='</select></label><label>'.$e($d['date_from']).' <input type="date" name="report_from" value="'.$e($from).'"></label><label>'.$e($d['date_to']).' <input type="date" name="report_to" value="'.$e($to).'"></label><button type="submit">'.$e($d['apply']).'</button></form>';}
  $html.='<div data-recent-results data-report-page="'.$page.'" data-total="'.max(0,$total).'">';
  $filtered=$urlFilter!==''||$status!=='all'||$from!==''||$to!=='';
  if($filtered||$sort!=='newest'){
   $reset=['en'=>'Reset filters','ru'=>'Сбросить фильтры','uk'=>'Скинути фільтри'][$lang];
   $html.='<a class="report-reset" href="/aivisiory/dashboard?project_id='.$project.'&amp;lang='.$lang.($serviceQuery?'&amp;'.$e(http_build_query($serviceQuery)):'').'#recent-reports">'.$reset.'</a>';
  }
  $html.='<p>'.$e($d['total']).': '.max(0,$total).'</p><p><small>'. $e(['ru'=>'Статусы действий относятся к текущему пользователю и URL, а не к отдельному анализу. «Выполнено» не означает подтверждение исправления.', 'uk'=>'Статуси дій стосуються поточного користувача та URL, а не окремої перевірки. «Виконано» не означає підтвердження виправлення.', 'en'=>'Action statuses belong to the current user and URL, not an individual check. Marked done does not mean independently verified.'][$lang]).'</small></p>';
  if(!$reports)$html.='<p role="status">'.$e($filtered?['en'=>'No reports match these filters.','ru'=>'По этим фильтрам отчётов нет.','uk'=>'За цими фільтрами звітів немає.'][$lang]:$d['empty']).'</p>';
  else {$html.='<div class="table-scroll" tabindex="0" role="region" aria-label="'.$e($d['title']).'"><table><thead><tr>';
   $columns=[
    ['URL','url','url_desc'],[$d['checked'],'oldest','newest'],[$d['issues'],'fewest_issues','most_issues'],
    [$d['passed'],'fewest_passed','passed'],['HTML / 100','low_score','score'],
    [$d['progress'],'least_progress','progress'],[$d['done'],'least_done','done']
   ];
   foreach($columns as [$label,$asc,$desc]){
    $active=$sort===$asc||$sort===$desc;
    $next=$active?($sort===$asc?$desc:$asc):($asc==='url'?$asc:$desc);
    $query=['project_id'=>$project,'lang'=>$lang,'report_url'=>$urlFilter,'report_status'=>$status,'report_from'=>$from,
     'report_to'=>$to,'report_sort'=>$next]+$serviceQuery;
    $html.='<th scope="col"'.($active?' aria-sort="'.($sort===$asc?'ascending':'descending').'"':'').'>'
     .'<a data-report-sort="'.$next.'" href="/aivisiory/dashboard?'.$e(http_build_query($query)).'#recent-reports">'
     .$e($label).' <span aria-hidden="true">'.($active?($sort===$asc?'↑':'↓'):'↕').'</span></a></th>';
   }
   $html.='<th scope="col">'.$e(['en'=>'Actions','ru'=>'Действия','uk'=>'Дії'][$lang]).'</th></tr></thead><tbody>';
   foreach($reports as $r){$url=$r['url']??'';$urlId=filter_var($r['url_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$checkId=filter_var($r['check_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$urlId||!$checkId||!is_string($url))continue;
    $filters=['report_url'=>$urlFilter,'report_status'=>$status,'report_from'=>$from,'report_to'=>$to,'report_sort'=>$sort,'report_page'=>$page]+$serviceQuery;
    $href='/aivisiory/seo-action-workspace?'.http_build_query(['project_id'=>$project,'url_id'=>$urlId,'check_id'=>$checkId,'lang'=>$lang]+$filters);
    $html.='<tr data-check-id="'.$checkId.'"><td>'.$e($url).'</td><td>'.$e($r['checked_at']??'—').'</td><td>'.max(0,(int)($r['issues']??0)).'</td><td>'.max(0,(int)($r['passed']??0)).'</td><td>'.CheckScore::badge($r,$lang).'</td><td>'.max(0,(int)($r['in_progress']??0)).'</td><td>'.max(0,(int)($r['marked_done']??0)).'</td><td>'.\AIVisiory\Seo\ReportListText::savedLink($project,$urlId,$checkId,$lang,$filters).' · <a href="'.$e($href).'">'.$e($d['open']).'</a></td></tr>';
   }$html.='</tbody></table></div>';
  }
  if($pages>1){$html.='<nav aria-label="'.$e($d['pagination']).'">';foreach([[$page-1,'previous'],[$page+$blocks,'next']] as [$target,$key]){if($target<1||$target>$pages)continue;$qs=http_build_query(['project_id'=>$project,'lang'=>$lang,'report_url'=>$urlFilter,'report_status'=>$status,'report_from'=>$from,'report_to'=>$to,'report_sort'=>$sort,'report_page'=>$target]+$serviceQuery);$html.='<a href="/aivisiory/dashboard?'.$e($qs).'#recent-reports">'.$e($d[$key]).'</a> ';}if($page+$blocks<=$pages){
   $args=['project_id'=>$project,'lang'=>$lang,'report_url'=>$urlFilter,'report_status'=>$status,'report_from'=>$from,'report_to'=>$to,'report_sort'=>$sort,'report_page'=>$page+$blocks]+$serviceQuery;
   $html.='<a class="grid-more" data-report-more href="?'.$e(http_build_query($args)).'#recent-reports"><span aria-hidden="true">↓</span> '.['ru'=>'Показать ещё','uk'=>'Показати ще','en'=>'Show more'][$lang].'</a> ';
  }
  $html.='<span aria-current="page">'.$page.' / '.$pages.'</span></nav>';}
  return $html.'</div><p><a href="/aivisiory/seo-reports?'.$e(http_build_query(['project_id'=>$project,'lang'=>$lang])).'">'.$e($d['all']).'</a></p></section>';
 }
}
