<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
require_once __DIR__.'/../Ui/Grid.php';
use AIVisiory\Ui\Grid;

/** Localized, accessible customer view for saved project link comparisons. */
final class ProjectComparisonView {
 public static function historyGrid(array $query,string $locale):Grid {
  $columns=match($locale){
   'en'=>['Report ID','Comparison','Target page','Saved (UTC)'],
   'uk'=>['ID звіту','Порівняння','Сторінка','Збережено (UTC)'],
   default=>['ID отчёта','Сравнение','Страница','Сохранено (UTC)']
  };
  $grid=Grid::live($query,$locale,20,array_combine(['id','mode','url','date'],$columns),'comparison');
  if($grid->blocks!==1)throw new \InvalidArgumentException('INVALID_PAGE');
  return $grid;
 }

 public static function modes(string $locale):array {
  return match($locale){
   'en'=>['links'=>'Internal links','keywords'=>'Keywords'],
   'uk'=>['links'=>'Внутрішні посилання','keywords'=>'Ключові слова'],
   default=>['links'=>'Внутренние ссылки','keywords'=>'Ключевые слова']
  };
 }

 public static function historyTable(array $history,Grid $grid,int $projectId,?int $reportId=null,?int $snapshot=null):string {
  if(!$history&&!$grid->fragment&&$grid->search==='')return '';
  $locale=$grid->language();
  [$title,$hint,$empty]=match($locale){
   'en'=>['Recent comparisons','ID or URL','No saved comparisons yet.'],
   'uk'=>['Останні порівняння','ID або URL','Збережених порівнянь поки немає.'],
   default=>['Последние сравнения','ID или URL','Сохранённых сравнений пока нет.']
  };
  $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $modes=self::modes($locale);
  $base=['project_id'=>$projectId,'lang'=>$locale];
  if($reportId)$base['report_id']=$reportId;
  $snapshot??=(int)($history[0]['snapshot']??0);
  if($snapshot>0)$base['comparison_snapshot']=$snapshot;
  $filters=['comparison_sort'=>$grid->sort,'comparison_dir'=>strtolower($grid->direction),'comparison_page'=>$grid->page];
  if($grid->search!=='')$filters['comparison_q']=$grid->search;
  $rows='';
  foreach($history as $item){
   $id=(int)($item['id']??0);
   if($id<1)continue;
   $mode=$modes[$item['comparison_mode']??'']??'—';
   $href='/aivisiory/project-seo-comparison?'.http_build_query(['report_id'=>$id]+$base+$filters,'','&').'#comparison-result';
   $rows.='<tr data-row-id="'.$id.'"><td><a href="'.$e($href).'" aria-label="#'.$id.' — '.$e($mode).'"'
     .($id===$reportId?' aria-current="true"':'').'>#'.$id.'</a></td><td>'.$e($mode).'</td>'
     .'<td><a href="'.$e($href).'">'.$e((string)($item['target_url']??'')).'</a></td>'
     .'<td>'.$e((string)($item['created_at']??'')).'</td></tr>';
  }
  $table=$grid->liveTable($base,(int)($history[0]['total']??count($history)),$title,$grid->labels(),$rows,$empty,$hint);
  return $grid->fragment?$table:'<section class="panel comparison-history"><h2>'.$title.'</h2>'.$table.'</section>';
 }

 public static function render(array $projects,array $pages,string $csrf,string $locale,int $projectId,?array $report=null,bool $hasError=false,array $history=[],?array $previousReport=null,?Grid $grid=null,?int $snapshot=null):string {
  if(!in_array($locale,['en','ru','uk'],true))$locale='ru';
  $d=[
   'en'=>['title'=>'Internal link comparison','intro'=>'Compare saved page link snapshots inside this project. Results are limited to the selected pages.','project'=>'Project','target'=>'Page to analyze','comparison'=>'Compare with pages','submit'=>'Analyze selected pages','need_pages'=>'Run a page analysis for at least two project URLs first so their link snapshots are available.','limit'=>'Select one to twenty-five other pages. This local analysis does not charge your balance.','select_one'=>'Select at least one other page.','select_many'=>'Select no more than 25 pages.','saved'=>'Saved comparison','reopen'=>'Open saved report','report_id'=>'Report ID','change'=>'Change since previous comparison','previous'=>'Previous','current'=>'Current','a19'=>'Orphan pages — selected sample','incoming'=>'Incoming internal links in sample','captured'=>'Link snapshots captured','sitewide'=>'A zero count applies only to the selected pages; it does not prove a site-wide orphan.','findings'=>'Evidence and recommendations','none'=>'No actionable recommendation was generated from this comparison.','back'=>'Dashboard','workspace'=>'Analysis workspace','source'=>'Source','scope'=>'Scope','error'=>'This request could not be completed. Refresh the page and try again.'],
   'ru'=>['title'=>'Сравнение внутренних ссылок','intro'=>'Сравните сохранённые снимки ссылок страниц в этом проекте. Результат относится только к выбранным страницам.','project'=>'Проект','target'=>'Анализируемая страница','comparison'=>'Сравнить со страницами','submit'=>'Проверить выбранные страницы','need_pages'=>'Сначала выполните анализ минимум двух URL проекта, чтобы сохранить снимки ссылок.','limit'=>'Выберите от одной до двадцати пяти других страниц. Локальный анализ не списывает средства.','select_one'=>'Выберите хотя бы одну другую страницу.','select_many'=>'Выберите не более 25 страниц.','saved'=>'Сохранённое сравнение','reopen'=>'Открыть сохранённый отчёт','report_id'=>'ID отчёта','change'=>'Изменение относительно прошлой проверки','previous'=>'Ранее','current'=>'Сейчас','a19'=>'Страницы без входящих ссылок в выборке','incoming'=>'Входящие внутренние ссылки в выборке','captured'=>'Снимки ссылок сохранены','sitewide'=>'Нулевое значение относится только к выбранным страницам и не доказывает проблему на всём сайте.','findings'=>'Доказательства и рекомендации','none'=>'По этому сравнению нет рекомендаций к действию.','back'=>'Личный кабинет','workspace'=>'Рабочее пространство анализа','source'=>'Источник','scope'=>'Область анализа','error'=>'Не удалось выполнить запрос. Обновите страницу и повторите действие.'],
   'uk'=>['title'=>'Порівняння внутрішніх посилань','intro'=>'Порівняйте збережені знімки посилань сторінок у проєкті. Результат стосується лише вибраних сторінок.','project'=>'Проєкт','target'=>'Сторінка для аналізу','comparison'=>'Порівняти зі сторінками','submit'=>'Перевірити вибрані сторінки','need_pages'=>'Спочатку виконайте аналіз щонайменше двох URL проєкту, щоб зберегти знімки посилань.','limit'=>'Виберіть від однієї до двадцяти п’яти інших сторінок. Локальний аналіз не списує кошти.','select_one'=>'Виберіть щонайменше одну іншу сторінку.','select_many'=>'Виберіть не більше 25 сторінок.','saved'=>'Збережене порівняння','reopen'=>'Відкрити збережений звіт','report_id'=>'ID звіту','change'=>'Зміна відносно попередньої перевірки','previous'=>'Раніше','current'=>'Зараз','a19'=>'Сторінки без вхідних посилань у вибірці','incoming'=>'Вхідні внутрішні посилання у вибірці','captured'=>'Знімки посилань збережені','sitewide'=>'Нульове значення стосується лише вибраних сторінок і не доводить проблему на всьому сайті.','findings'=>'Докази та рекомендації','none'=>'Для цього порівняння немає рекомендацій до дії.','back'=>'Кабінет','workspace'=>'Робочий простір аналізу','source'=>'Джерело','scope'=>'Обсяг аналізу','error'=>'Не вдалося виконати запит. Оновіть сторінку й повторіть дію.'],
  ][$locale];
  $e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $projectOptions='';foreach($projects as $p){$id=(int)($p['id']??0);if($id<1)continue;$projectOptions.='<option value="'.$id.'"'.($id===$projectId?' selected':'').'>'.$e($p['hostname']??'').'</option>';}
  $pageOptions='';foreach($pages as $p){$id=(int)($p['id']??0);if($id<1)continue;$pageOptions.='<option value="'.$id.'" data-check-id="'.(int)($p['check_id']??0).'">'.$e($p['url']??'').'</option>';}
  $form=$pages===[]?'<p class="notice">'.$e($d['need_pages']).'</p>':'<form method="post" action="/aivisiory/project-seo-comparison" id="project-comparison-form"><input type="hidden" name="csrf" value="'.$e($csrf).'"><input type="hidden" name="project_id" value="'.$projectId.'"><input type="hidden" name="lang" value="'.$locale.'"><input type="hidden" name="mode" value="links"><input type="hidden" name="response_format" value="page"><input type="hidden" name="comparison_ids" id="comparison-ids" value="[]"><input type="hidden" name="check_id" id="comparison-check-id" value=""><label for="comparison-target">'.$e($d['target']).'</label><select id="comparison-target" name="url_id" required>'.$pageOptions.'</select><label for="comparison-pages">'.$e($d['comparison']).'</label><select id="comparison-pages" name="comparison_ids_select[]" data-min-message="'.$e($d['select_one']).'" data-max-message="'.$e($d['select_many']).'" multiple size="8" required>'.$pageOptions.'</select><p>'.$e($d['limit']).'</p><button type="submit">'.$e($d['submit']).'</button></form><script src="/aivisiory/assets/js/project-comparison.js" defer></script>';
  $saved='';
  $openForm=$projectId>0?'<form method="get" action="/aivisiory/project-seo-comparison"><input type="hidden" name="project_id" value="'.$projectId.'"><input type="hidden" name="lang" value="'.$locale.'"><label for="comparison-report-id">'.$e($d['report_id']).'</label><input id="comparison-report-id" type="number" name="report_id" min="1" required><button type="submit">'.$e($d['reopen']).'</button></form>':'';
  $historyHtml=self::historyTable($history,$grid??self::historyGrid([],$locale),$projectId,$report['id']??null,$snapshot);
  if($report!==null){
   $a19=$report['report']['canonical_factor_report']['factors']['A19']??[];$evidence=is_array($a19['evidence']??null)?$a19['evidence']:[];$incoming=$evidence['selected_sample_incoming_links']??'—';$status=$a19['status']??'NOT_MEASURED';$provenance=$evidence['link_snapshot_provenance']??[];$earliest=is_array($provenance)?($provenance['earliest_captured_at']??'—'):'—';$latest=is_array($provenance)?($provenance['latest_captured_at']??'—'):'—';
   $saved.='<section id="comparison-result" class="panel comparison-result"><h2>'.$e($d['saved']).' #'.$e($report['id']??'').'</h2><p><strong>'.$e($d['a19']).':</strong> '.$e($status).'</p><p>'.$e($d['incoming']).': <strong>'.$e($incoming).'</strong></p><p>'.$e($d['captured']).': '.$e($earliest).' — '.$e($latest).'</p><p>'.$e($d['sitewide']).'</p><p>'.$e($d['source']).': '.$e($report['source']??'').'</p>';
   $actions=$report['report']['actionable_summary']['findings']??[];
   if($previousReport!==null&&($report['comparison_mode']??null)==='links'&&($previousReport['comparison_mode']??null)==='links'){$previousA19=$previousReport['report']['canonical_factor_report']['factors']['A19']??[];$previousCount=$previousA19['evidence']['selected_sample_incoming_links']??'—';$previousStatus=$previousA19['status']??'NOT_MEASURED';$saved.='<section class="comparison-delta" aria-live="polite"><h3>'.$e($d['change']).'</h3><p>'.$e($d['previous']).' #'.$e($previousReport['id']??'').' → '.$e($d['current']).' #'.$e($report['id']??'').'</p><p>'.$e($d['a19']).': '.$e($previousStatus).' → '.$e($status).'</p><p>'.$e($d['incoming']).': '.$e($previousCount).' → '.$e($incoming).'</p></section>';}
   if(!is_array($actions)||$actions===[])$saved.='<h3>'.$e($d['findings']).'</h3><p>'.$e($d['none']).'</p>';
   else{$saved.='<h3>'.$e($d['findings']).'</h3><ol>';foreach(array_slice($actions,0,30) as $item){if(!is_array($item))continue;$saved.='<li><strong>'.$e($item['id']??'').'</strong> — '.$e($item['evidence']??'').'<br>'.$e($item['recommendation']??'').'</li>';}$saved.='</ol>';}
   $saved.='<p><a href="/aivisiory/project-seo-comparison?'.http_build_query(['project_id'=>$projectId,'lang'=>$locale]).'">'.$e($d['submit']).'</a></p></section>';
  }
  $title=$e($d['title']);$lang=$locale==='uk'?'uk':$locale;
  return '<!doctype html><html lang="'.$lang.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — '.$title.'</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><link rel="stylesheet" href="/aivisiory/assets/css/project-comparisons.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head><body class="comparison-page"><header class="top"><a class="brand" href="/aivisiory/ru/">AIVisiory<span>.com</span></a><nav><a href="/aivisiory/dashboard?lang='.$locale.'">'.$e($d['back']).'</a><a href="/aivisiory/analysis-workspace?project_id='.$projectId.'&amp;lang='.$locale.'">'.$e($d['workspace']).'</a></nav><nav class="locale-switch"><a href="?project_id='.$projectId.'&amp;lang=ru">RU</a> · <a href="?project_id='.$projectId.'&amp;lang=uk">UA</a> · <a href="?project_id='.$projectId.'&amp;lang=en">EN</a></nav></header><main class="shell"><p class="eyebrow">AIVisiory</p><h1>'.$title.'</h1><p>'.$e($d['intro']).'</p>'.($hasError?'<p class="notice" role="alert">'.$e($d['error']).'</p>':'').($projectOptions!==''?'<form method="get" action="/aivisiory/project-seo-comparison"><label for="project-select">'.$e($d['project']).'</label><select id="project-select" name="project_id">'.$projectOptions.'</select><input type="hidden" name="lang" value="'.$locale.'"><button type="submit">'.$e($d['project']).'</button></form>':'').'<section class="panel">'.$form.'</section><section class="panel">'.$openForm.'</section>'.$historyHtml.$saved.'</main></body></html>';
 }
}
