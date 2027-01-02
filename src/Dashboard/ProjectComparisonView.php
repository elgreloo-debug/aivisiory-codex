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

 public static function pickerGrid(array $query,string $locale):Grid {
  $date=match($locale){'en'=>'Snapshot (UTC)','uk'=>'Знімок (UTC)',default=>'Снимок (UTC)'};
  $grid=Grid::live($query,$locale,20,['date'=>$date,'url'=>'URL'],'pick');
  if($grid->blocks!==1)throw new \InvalidArgumentException('INVALID_PAGE');
  return $grid;
 }

 public static function pickerTable(array $pages,Grid $grid,int $projectId,?int $reportId=null,?int $snapshot=null):string {
  $locale=$grid->language();
  [$title,$hint,$empty,$target,$compare]=match($locale){
   'en'=>['Pages to compare','URL or date','No eligible pages.','Target','Compare'],
   'uk'=>['Сторінки для порівняння','URL або дата','Немає доступних сторінок.','Цільова','Порівняти'],
   default=>['Страницы для сравнения','URL или дата','Нет доступных страниц.','Целевая','Сравнить']
  };
  $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $base=['project_id'=>$projectId,'lang'=>$locale];
  if($reportId)$base['report_id']=$reportId;
  $snapshot??=(int)($pages[0]['snapshot']??0);
  if($snapshot>0)$base['pick_snapshot']=$snapshot;
  $rows='';
  foreach($pages as $page){
   $id=(int)($page['id']??0);
   $check=(int)($page['check_id']??0);
   if($id<1||$check<1)continue;
   $url=$e((string)($page['url']??''));
   $rows.='<tr data-row-id="'.$id.'" data-check-id="'.$check.'"><td class="comparison-url">'.$url.'</td>'
    .'<td class="comparison-choice"><input type="radio" name="pick_target" value="'.$id.'" data-pick-target disabled aria-label="'.$target.' · '.$url.'"></td>'
    .'<td class="comparison-choice"><input type="checkbox" value="'.$id.'" data-pick-page disabled aria-label="'.$compare.' · '.$url.'"></td>'
    .'<td class="comparison-date">'.$e((string)($page['snapshot_at']??'')).'</td></tr>';
  }
  $labels=$grid->labels();
  return $grid->liveTable($base,(int)($pages[0]['total']??count($pages)),$title,
   ['url'=>$labels['url'],'target'=>$target,'compare'=>$compare,'date'=>$labels['date']],$rows,$empty,$hint);
 }

 /** Keep the POST controls outside both GET forms. Search and paging must never send drafts or CSRF values. */
 private static function picker(array $pages,Grid $grid,int $projectId,?int $reportId,?int $snapshot,string $csrf,array $d,?array $review):string {
  $locale=$grid->language();
  [$title,$guide,$remove,$refresh,$noScript,$back]=match($locale){
   'en'=>['Choose pages','Only pages with links from their latest successful check appear here. Run a new analysis if a page is missing. Search keeps your selections.',
    'Remove','The pages have changed. Refresh before comparing.','Enable JavaScript to select pages.','Back to selection'],
   'uk'=>['Виберіть сторінки','У списку лише сторінки, для яких остання перевірка успішно зберегла посилання. Якщо сторінки немає, повторіть аналіз. Пошук зберігає ваш вибір.',
    'Прибрати','Сторінки змінилися. Оновіть список перед порівнянням.','Увімкніть JavaScript, щоб вибрати сторінки.','До вибраних сторінок'],
   default=>['Выберите страницы','Здесь видны страницы, для которых последняя проверка успешно сохранила ссылки. Если страницы нет, повторите анализ. Поиск сохраняет ваш выбор.',
    'Убрать','Страницы изменились. Обновите список перед сравнением.','Включите JavaScript, чтобы выбрать страницы.','К выбранным страницам']
  };
  $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  return '<div id="comparison-picker"><h2>'.$title.'</h2><p>'.$guide.'</p>'
   .'<form method="post" action="/aivisiory/project-seo-comparison" id="project-comparison-form" data-review="'.$e(json_encode($review,JSON_THROW_ON_ERROR)).'" data-remove="'.$remove
   .'" data-max-message="'.$e($d['select_many']).'" data-min-message="'.$e($d['select_one']).'" data-changed="'.$refresh.'">'
   .'<input type="hidden" name="csrf" value="'.$e($csrf).'"><input type="hidden" name="project_id" value="'.$projectId.'">'
   .'<input type="hidden" name="lang" value="'.$locale.'"><input type="hidden" name="mode" value="links">'
   .'<input type="hidden" name="response_format" value="page">'
   .'<input type="hidden" name="url_id" id="comparison-target" value="">'
   .'<input type="hidden" name="comparison_checks" id="comparison-checks" value="[]">'
   .'<input type="hidden" name="comparison_ids" id="comparison-ids" value="[]">'
   .'<input type="hidden" name="check_id" id="comparison-check-id" value="">'
   .'<div id="comparison-selection"><p><strong>'.$e($d['target']).'</strong> · <span id="comparison-current" aria-live="polite">—</span></p>'
   .'<p><strong>'.$e($d['comparison']).'</strong> · <span id="comparison-count" role="status">0 / 25</span></p>'
   .'<ul id="comparison-pages" hidden></ul><p>'.$e($d['limit']).'</p>'
   .'<p id="comparison-issue" role="alert" hidden></p><noscript><p>'.$noScript.'</p></noscript>'
   .'<button type="submit" disabled>'.$e($d['submit']).'</button></div></form>'
   .self::pickerTable($pages,$grid,$projectId,$reportId,$snapshot)
   .'<a href="#comparison-selection">'.$back.'</a><script src="/aivisiory/assets/js/project-comparison.js" defer></script></div>';
 }

 public static function render(array $projects,array $pages,string $csrf,string $locale,int $projectId,?array $report=null,bool $hasError=false,array $history=[],?array $previousReport=null,?Grid $grid=null,?int $snapshot=null,?Grid $pickGrid=null,?int $pickSnapshot=null,?bool $canCompare=null,?array $review=null):string {
  if(!in_array($locale,['en','ru','uk'],true))$locale='ru';
  $d=[
   'en'=>['title'=>'Internal link comparison','intro'=>'Compare saved page link snapshots inside this project. Results are limited to the selected pages.','project'=>'Project','target'=>'Page to analyze','comparison'=>'Compare with pages','submit'=>'Analyze selected pages','need_pages'=>'Run or repeat an analysis of at least two pages. Each page needs links saved by its latest check.','limit'=>'Select one to twenty-five other pages. This local analysis does not charge your balance.','select_one'=>'Select at least one other page.','select_many'=>'Select no more than 25 pages.','saved'=>'Saved comparison','reopen'=>'Open saved report','report_id'=>'Report ID','change'=>'Change since previous comparison','previous'=>'Previous','current'=>'Current','a19'=>'Orphan pages — selected sample','incoming'=>'Incoming internal links in sample','captured'=>'Link snapshots captured','sitewide'=>'A zero count applies only to the selected pages; it does not prove a site-wide orphan.','findings'=>'Evidence and recommendations','none'=>'No actionable recommendation was generated from this comparison.','back'=>'Dashboard','workspace'=>'Analysis workspace','source'=>'Source','scope'=>'Scope','error'=>'This request could not be completed. Refresh the page and try again.'],
   'ru'=>['title'=>'Сравнение внутренних ссылок','intro'=>'Сравните сохранённые снимки ссылок страниц в этом проекте. Результат относится только к выбранным страницам.','project'=>'Проект','target'=>'Анализируемая страница','comparison'=>'Сравнить со страницами','submit'=>'Проверить выбранные страницы','need_pages'=>'Запустите или повторите анализ хотя бы двух страниц. Для сравнения нужны ссылки, сохранённые при последней проверке каждой страницы.','limit'=>'Выберите от одной до двадцати пяти других страниц. Локальный анализ не списывает средства.','select_one'=>'Выберите хотя бы одну другую страницу.','select_many'=>'Выберите не более 25 страниц.','saved'=>'Сохранённое сравнение','reopen'=>'Открыть сохранённый отчёт','report_id'=>'ID отчёта','change'=>'Изменение относительно прошлой проверки','previous'=>'Ранее','current'=>'Сейчас','a19'=>'Страницы без входящих ссылок в выборке','incoming'=>'Входящие внутренние ссылки в выборке','captured'=>'Снимки ссылок сохранены','sitewide'=>'Нулевое значение относится только к выбранным страницам и не доказывает проблему на всём сайте.','findings'=>'Доказательства и рекомендации','none'=>'По этому сравнению нет рекомендаций к действию.','back'=>'Личный кабинет','workspace'=>'Рабочее пространство анализа','source'=>'Источник','scope'=>'Область анализа','error'=>'Не удалось выполнить запрос. Обновите страницу и повторите действие.'],
   'uk'=>['title'=>'Порівняння внутрішніх посилань','intro'=>'Порівняйте збережені знімки посилань сторінок у проєкті. Результат стосується лише вибраних сторінок.','project'=>'Проєкт','target'=>'Сторінка для аналізу','comparison'=>'Порівняти зі сторінками','submit'=>'Перевірити вибрані сторінки','need_pages'=>'Запустіть або повторіть аналіз щонайменше двох сторінок. Для порівняння потрібні посилання з останньої перевірки кожної сторінки.','limit'=>'Виберіть від однієї до двадцяти п’яти інших сторінок. Локальний аналіз не списує кошти.','select_one'=>'Виберіть щонайменше одну іншу сторінку.','select_many'=>'Виберіть не більше 25 сторінок.','saved'=>'Збережене порівняння','reopen'=>'Відкрити збережений звіт','report_id'=>'ID звіту','change'=>'Зміна відносно попередньої перевірки','previous'=>'Раніше','current'=>'Зараз','a19'=>'Сторінки без вхідних посилань у вибірці','incoming'=>'Вхідні внутрішні посилання у вибірці','captured'=>'Знімки посилань збережені','sitewide'=>'Нульове значення стосується лише вибраних сторінок і не доводить проблему на всьому сайті.','findings'=>'Докази та рекомендації','none'=>'Для цього порівняння немає рекомендацій до дії.','back'=>'Кабінет','workspace'=>'Робочий простір аналізу','source'=>'Джерело','scope'=>'Обсяг аналізу','error'=>'Не вдалося виконати запит. Оновіть сторінку й повторіть дію.'],
  ][$locale];
  $e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $projectOptions='';foreach($projects as $p){$id=(int)($p['id']??0);if($id<1)continue;$projectOptions.='<option value="'.$id.'"'.($id===$projectId?' selected':'').'>'.$e($p['hostname']??'').'</option>';}
  $canCompare??=count($pages)>=2;
  $form=$canCompare?self::picker($pages,$pickGrid??self::pickerGrid([],$locale),$projectId,$report['id']??null,$pickSnapshot,$csrf,$d,$review)
   :'<p class="notice">'.$e($d['need_pages']).'</p>';
  if($review!==null){
   [$notice,$missing,$targetMissing]=match($locale){
    'ru'=>['Проверки изменились. Сравнение не сохранено. Проверьте выбор и подтвердите его ещё раз.',
        'Исключены недоступные страницы','Выберите основную страницу заново.'],
    'uk'=>['Перевірки змінилися. Порівняння не збережено. Перегляньте вибір і підтвердьте його ще раз.',
        'Вилучено недоступні сторінки','Виберіть основну сторінку знову.'],
    'en'=>['Checks changed. The comparison was not saved. Review your selection and confirm again.',
        'Unavailable pages removed','Choose a new target page.']
   };
   $removed=0;
   $updates='';
   foreach($review as $entry){
    if(!$entry)$removed++;
    elseif($entry['updated'])$updates.='<li class="comparison-url">'.$e($entry['url']).' · #'.$e($entry['checkId']).'</li>';
   }
   $form='<div class="notice" id="comparison-review" role="alert" tabindex="-1"><strong>'.$notice.'</strong>'.
       ($updates?'<ul>'.$updates.'</ul>':'').($removed?'<p>'.$missing.' · '.$removed.'</p>':'').
       (!$review[0]?'<p>'.$targetMissing.'</p>':'').'</div>'.$form;
  }
  $saved='';
  $openForm=$projectId>0?'<form method="get" action="/aivisiory/project-seo-comparison"><input type="hidden" name="project_id" value="'.$projectId.'"><input type="hidden" name="lang" value="'.$locale.'"><label for="comparison-report-id">'.$e($d['report_id']).'</label><input id="comparison-report-id" type="number" name="report_id" min="1" required><button type="submit">'.$e($d['reopen']).'</button></form>':'';
  $historyHtml=self::historyTable($history,$grid??self::historyGrid([],$locale),$projectId,$report['id']??null,$snapshot);
  if($report!==null){
   require_once __DIR__.'/ProjectComparisonResult.php';
   $saved=ProjectComparisonResult::render($report,$previousReport,$locale,$projectId,$d);
  }
  $scope='?project_id='.$projectId.($report?'&amp;report_id='.(int)$report['id']:'');
  $title=$e($d['title']);$lang=$locale==='uk'?'uk':$locale;
  return '<!doctype html><html lang="'.$lang.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — '.$title.'</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><link rel="stylesheet" href="/aivisiory/assets/css/project-comparisons.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head><body class="comparison-page"><header class="top"><a class="brand" href="/aivisiory/'.$locale.'/">AIVisiory<span>.com</span></a><nav><a href="/aivisiory/dashboard?lang='.$locale.'">'.$e($d['back']).'</a><a href="/aivisiory/analysis-workspace?project_id='.$projectId.'&amp;lang='.$locale.'">'.$e($d['workspace']).'</a></nav><nav class="locale-switch"><a href="'.$scope.'&amp;lang=ru">RU</a> · <a href="'.$scope.'&amp;lang=uk">UA</a> · <a href="'.$scope.'&amp;lang=en">EN</a></nav></header><main class="shell"><p class="eyebrow">AIVisiory</p><h1>'.$title.'</h1><p>'.$e($d['intro']).'</p>'.($hasError?'<p class="notice" role="alert">'.$e($d['error']).'</p>':'').($projectOptions!==''?'<form method="get" class="picker" action="/aivisiory/project-seo-comparison"><label for="project_id">'.$e($d['project']).'</label><select id="project_id" name="project_id">'.$projectOptions.'</select><input type="hidden" name="lang" value="'.$locale.'"><button type="submit">'.$e($d['project']).'</button></form>':'').'<section class="panel">'.$form.'</section><section class="panel">'.$openForm.'</section>'.$historyHtml.$saved.'</main></body></html>';
 }
}
