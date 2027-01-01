<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
require_once __DIR__.'/../Ui/CabinetAssets.php';
require_once __DIR__.'/../Google/ProjectReports.php';
require_once __DIR__.'/../Account/SessionTabs.php';
require_once __DIR__.'/../Navigation/Breadcrumbs.php';
require_once __DIR__.'/../Navigation/ClientRail.php';
require_once __DIR__.'/DashboardLocalization.php';require_once __DIR__.'/RecentReports.php';
use AIVisiory\Navigation\Breadcrumbs;
use AIVisiory\ServiceWorkbench\{Text,Catalog};
require_once __DIR__.'/../ServiceWorkbench/Text.php';
require_once __DIR__.'/../ServiceWorkbench/Catalog.php';
require_once __DIR__.'/../Ui/CheckScore.php';
use AIVisiory\Ui\CheckScore;
require_once __DIR__.'/Today.php';
require_once __DIR__.'/../Account/CabinetMenu.php';
final class DashboardView {
 public static function services(array $rows,int $project,string $locale,array $historyData,array $seo,bool $fragment=false):string {
  if(!$project)return '';
  $e=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  [$heading,$empty,$history]=match($locale){
   'ru'=>['Мои отчёты сервисов','У вас пока нет отчётов сервисов в этом проекте.','История и запуск анализа'],
   'uk'=>['Мої звіти сервісів','У вас ще немає звітів сервісів у цьому проєкті.','Історія та запуск аналізу'],
   default=>['My service reports','You have no service reports in this project yet.','History and new analysis']
  };
  [$filters,$kind,$state,$number,$from,$to,$sort,$newest,$oldest,$issues,$all,$apply,$reset,$none,$prev,$next,$found,$issueLabel]=match($locale){
   'ru'=>['Поиск и фильтры','Сервис','Статус','Номер отчёта','Дата с','Дата по','Сортировка','Сначала новые','Сначала старые','Сначала больше проблем','Все','Применить','Сбросить фильтры','По этим условиям отчётов нет.','Назад','Далее','Найдено','Проблемы'],
   'uk'=>['Пошук і фільтри','Сервіс','Статус','Номер звіту','Дата від','Дата до','Сортування','Спочатку нові','Спочатку старі','Спочатку більше проблем','Усі','Застосувати','Скинути фільтри','За цими умовами звітів немає.','Назад','Далі','Знайдено','Проблеми'],
   default=>['Search and filters','Service','Status','Report number','From','To','Sort by','Newest first','Oldest first','Most issues first','All','Apply','Reset filters','No reports match these filters.','Previous','Next','Found','Issues']
  };
  $t=Text::get($locale);
  $catalog=Catalog::all();
  $base=['project_id'=>$project,'lang'=>$locale]+$seo;
  $queryParams=$historyData['query']??[];
  $page=$historyData['page']??1;
  $pages=$historyData['pages']??1;
  $blocks=(int)($queryParams['service_blocks']??1);
  $end=min($pages,$page+$blocks-1);
  $total=$historyData['total']??count($rows);
  $link=static fn(array $params)=>'/aivisiory/dashboard?'.$e(http_build_query($base+$params)).'#service-history';
  $html='<section class="panel" tabindex="-1" id="service-history"><h2>'.$heading.'</h2>';
  $controls=$html;
  $html='';
  if($rows||$queryParams||!empty($historyData['kinds'])){
   $labels=Text::history($locale);
   $sorts=['newest'=>$newest,'oldest'=>$oldest,'issues'=>$issues]+$labels['sorts'];
   if(($queryParams['service_order']??'')==='most_issues')$queryParams['service_order']='issues';
   unset($sorts['most_issues']);
   $sorts['fewest_issues']=$issueLabel.' ↑';
   $error=match($locale){
    'ru'=>'Не удалось обновить список отчётов. Проверьте фильтры и повторите попытку.',
    'uk'=>'Не вдалося оновити список звітів. Перевірте фільтри й повторіть спробу.',
    default=>'Could not update the report list. Check the filters and try again.'
   };
   $controls.='<label>'.$e($labels['search']).'<input type="search" form="service-history-filter" name="service_q" maxlength="200" placeholder="'.$e($labels['hint']).'" value="'.$e($queryParams['service_q']??'').'" aria-controls="service-history-results"></label>';
   $options=[''=>$all];
   foreach($historyData['kinds']??[] as $id=>$count)$options[$id]=Catalog::title((string)$id,$locale,$catalog).' ('.$count.')';
   $selectedKind=$queryParams['service_kind']??'';
   if(!isset($options[$selectedKind]))$options[$selectedKind]=Catalog::title($selectedKind,$locale,$catalog).' (0)';
   $states=[''=>$all];
   foreach(['PARTIAL','NEEDS_DATA','NEEDS_CONNECTION'] as $key)$states[$key]=Text::state($key,$t);
   $controls.='<details'.(array_diff_key($queryParams,['service_page'=>1])?' open':'').'><summary>'.$filters.'</summary><form id="service-history-filter" method="get" action="/aivisiory/dashboard#service-history">';
   foreach($base as $key=>$value)$controls.='<input type="hidden" name="'.$e(isset($seo[$key])?'keep_'.$key:$key).'" value="'.$e($value).'">';
   foreach(['service_kind'=>[$kind,$options,''],'service_state'=>[$state,$states,''],'service_order'=>[$sort,$sorts,'newest']] as $key=>[$label,$values,$default]){
    $controls.='<label>'.$label.'<select name="'.$key.'">';
    foreach($values as $value=>$text)$controls.='<option value="'.$e($value).'"'.(($queryParams[$key]??$default)===(string)$value?' selected':'').'>'.$e($text).'</option>';
    $controls.='</select></label>';
   }
   foreach(['service_number'=>$number,'service_from'=>$from,'service_to'=>$to] as $key=>$label){
    $attr=$key==='service_number'?'type="search" inputmode="numeric" maxlength="19" pattern="[1-9][0-9]*"':'type="date" min="1000-01-01" max="9999-12-31"';
    $controls.='<label>'.$label.'<input '.$attr.' name="'.$key.'" value="'.$e($queryParams[$key]??'').'"></label>';
   }
   $controls.='<button type="submit">'.$apply.'</button></form></details>';
   $controls.='<div role="status" data-service-status data-loading="'.$e($t['loading']).'" data-failed="'.$e($error).'"></div>';
   if($queryParams)$html.='<a class="service-reset" href="'.$link([]).'">'.$reset.'</a>';
   $html.='<p class="service-count">'.$found.' · '.(int)$total.'</p>';
  }
  if(!$rows)$html.='<p>'.($queryParams?$none:$empty).'</p>';
  else{
   $html.='<ol class="service-reports">';
   foreach($rows as $row){
    $id=(int)$row['id'];
    $title=$e(Catalog::title($row['service_id'],$locale,$catalog)).' #'.$id;
    $query=['project_id'=>$project,'lang'=>$locale,'report_kind'=>'service','report_id'=>$id];
    $html.='<li data-service-row="'.$id.'"><div><a href="'.$e(Text::link($project,$locale,$id).($seo||$queryParams?'&'.http_build_query($seo+$queryParams):'').'#service-content').'">'.$title.'</a>'
     .'<small>'.$e($row['created_at']).' · '.$e(Text::state($row['state'],$t)).' · '.$issueLabel.' '.(int)($row['issues']??0).'</small></div>';
    foreach(['pdf','csv'] as $type){
     $href='/aivisiory/api/local-reports?'.http_build_query($query+['format'=>$type]);
     $html.='<a href="'.$e($href).'" aria-label="'.strtoupper($type).' · '.$title.'">'.strtoupper($type).'</a>';
    }
    $html.='</li>';
   }
   $html.='</ol>';
   if($pages>1){
    $html.='<nav aria-label="'.$heading.'">';
    if($page>1)$html.='<a rel="prev" href="'.$link(['service_page'=>$page-1,'service_blocks'=>1]+$queryParams).'">'.$prev.'</a> ';
    $range=$page===$end?(string)$page:$page.'–'.$end;
    $html.='<span aria-current="page">'.$range.' / '.$pages.'</span>';
    if($end<$pages){
     $more=['ru'=>'Показать ещё','uk'=>'Показати ще','en'=>'Show more'][$locale];
     // Slide the restorable window by one page once the SQL limit of five blocks is reached.
     $target=$blocks<5?['service_blocks'=>$blocks+1]:['service_page'=>$page+1,'service_blocks'=>5];
     $html.=' <a data-service-more aria-controls="service-history-results" href="'.$link($target+$queryParams).'"><span aria-hidden="true">↓</span> '.$more.'</a>';
     $html.=' <a rel="next" href="'.$link(['service_page'=>$end+1,'service_blocks'=>1]+$queryParams).'">'.$next.'</a>';
    }
    $html.='</nav>';
   }
  }
  $result='<div id="service-history-results" data-first="'.$page.'" data-last="'.$end.'" data-pages="'.$pages.'" data-total="'.$total.'">'.$html.'</div>';
  if($fragment)return $result;
  $version=substr(hash_file('sha256',__DIR__.'/../../public/assets/js/dashboard-service-history.js'),0,12);
  return $controls.$result.'<a href="'.$e(Text::link($project,$locale)).'#service-workbench">'.$history.'</a></section>'
   .'<script defer src="/aivisiory/assets/js/dashboard-service-history.js?v='.$version.'"></script>';
 }
 private static function projectSearch(array $search,string $locale,array $context):string {
  [$title,$button,$empty,$clear,$prev,$next]=match($locale){
   'ru'=>['Поиск проекта по домену','Найти','Доступных проектов с таким доменом нет.','Очистить поиск','Назад','Далее'],
   'uk'=>['Пошук проєкту за доменом','Знайти','Доступних проєктів із таким доменом немає.','Очистити пошук','Назад','Далі'],
   default=>['Find a project by domain','Find','No available projects match this domain.','Clear search','Previous','Next']
  };
  $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $base=['lang'=>$locale]+$context;
  $link=static fn($params)=>'/aivisiory/dashboard?'.$e(http_build_query($base+$params)).'#project-search';
  $html='<section id="project-search" tabindex="-1"><form role="search" method="get" action="/aivisiory/dashboard#project-search">';
  foreach($base as $key=>$value){
   $name=in_array($key,['lang','project_id'],true)?$key:'keep_'.$key;
   $html.='<input type="hidden" name="'.$e($name).'" value="'.$e($value).'">';
  }
  $html.='<label for="domain-search">'.$title.'</label><input type="search" id="domain-search" name="project_search" maxlength="253" value="'.$e($search['term']??'').'"><button>'.$button.'</button></form>';
  if($search){
   $html.='<a class="clear-search" href="'.$link([]).'">'.$clear.'</a>';
   if(!$search['matches'])$html.='<p role="status">'.$empty.'</p>';
   else{
    $html.='<p role="status">'.$title.' · '.$search['count'].'</p><ul>';
    foreach($search['matches'] as $row){
     $html.='<li><a href="/aivisiory/dashboard?lang='.$locale.'&amp;project_id='.(int)$row['id'].'#projects">'.$e($row['hostname']).'</a></li>';
    }
    $html.='</ul>';
    $n=$search['number'];
    if($search['last']>1){
     $html.='<nav aria-label="'.$title.'">';
     if($n>1)$html.='<a rel="prev" href="'.$link(['project_search'=>$search['term'],'search_page'=>$n-1]).'">'.$prev.'</a> ';
     $html.='<span aria-current="page">'.$n.' / '.$search['last'].'</span>';
     if($n<$search['last'])$html.=' <a rel="next" href="'.$link(['project_search'=>$search['term'],'search_page'=>$n+1]).'">'.$next.'</a>';
     $html.='</nav>';
    }
   }
  }
  return $html.'</section>';
 }
 private static function traffic(array $rows,int $project,string $locale,bool $googleEnabled):string {
  if (!$rows || !$project) return '';
  $tr=static fn($ru,$uk,$en)=>match($locale){'ru'=>$ru,'uk'=>$uk,default=>$en};
  $groups=[
   ''=>$tr('Все загруженные страницы','Усі завантажені сторінки','All loaded pages'),
   'events'=>$tr('Нет ключевых событий','Немає ключових подій','No key events'),
   'near-top'=>$tr('Рядом с топ-10','Поруч із топ-10','Close to the top 10'),
   'no-clicks'=>$tr('Показы без кликов','Покази без кліків','Impressions without clicks')
  ];
  $title=$tr('Трафик снизился · сохранённые сравнения','Трафік знизився · збережені порівняння','Traffic drops · saved comparisons');
  $html='<section class="panel traffic-watch"><h2>'.$title.'</h2>';
  foreach ($rows as $i=>$r) {
   if ($i===1) $html.='<details><summary>'.$tr('Ещё','Ще','More').' ('.(count($rows)-1).')</summary>';
   $ga=$r['source']==='ga4';
   $metric=$ga?$tr('GA4 · сеансы по URL','GA4 · сеанси за URL','GA4 · sessions by URL'):$tr('GSC · клики','GSC · кліки','GSC · clicks');
   $before=(int)$r['previous_value'];
   $now=(int)$r['current_value'];
   $drop=round(100*($before-$now)/$before,1);
   $href='/aivisiory/analysis-workspace?lang='.$locale.'&amp;project_id='.$project.
    ($googleEnabled?'&amp;google=1#'.($ga?'ga4':'gsc'):'&amp;focus_service='.($ga?'ga4':'gsc').'#service-workbench');
   $html.='<div class="watch-item"><div><strong>−'.$drop.'%</strong> '.$metric.' · '.$before.' → '.$now
    .'<br>'.$groups[$r['group']].' · '.(int)$r['matched_pages'].' / '.(int)$r['total_pages'].' URL'
    .($r['limited']?$tr(' · неполные данные',' · неповні дані',' · partial data'):'')
    .'<br>'.(int)$r['days'].$tr(' дней по ',' днів до ',' days ending ').htmlspecialchars($r['period_end'],ENT_QUOTES,'UTF-8')
    .'</div><a href="'.$href.'">'.($googleEnabled?$tr('Проверить в ','Перевірити в ','Review in '):$tr('Импорт ','Імпорт ','Import ')).($ga?'GA4':'GSC').' →</a></div>';
  }
  return $html.(count($rows)>1?'</details>':'').'</section>';
 }

 private static function projectRows(array $projects,string $locale,string $role,string $csrf,array $scope):array {
  $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $dictionary=[
   'ru'=>['no_analysis'=>'Нет подтверждённого анализа','no_projects'=>'Проектов пока нет.','projects'=>'Проекты','added'=>'Добавлен','status'=>'Состояние','open'=>'Открыть отчёты','site'=>'Сайт','add_site'=>'Добавить сайт','domain'=>'Домен сайта','create'=>'Создать проект','projects_count'=>'Проекты','on_page'=>'На этой странице','analyses'=>'SEO-анализы','no_data'=>'Нет подтверждённых данных','after_analysis'=>'После анализа URL','select_project'=>'Выберите проект','logout'=>'Выйти'],
   'uk'=>['no_analysis'=>'Немає підтвердженого аналізу','no_projects'=>'Проєктів поки немає.','projects'=>'Проєкти','added'=>'Додано','status'=>'Стан','open'=>'Відкрити звіти','site'=>'Сайт','add_site'=>'Додати сайт','domain'=>'Домен сайту','create'=>'Створити проєкт','projects_count'=>'Проєкти','on_page'=>'На цій сторінці','analyses'=>'SEO-аналізи','no_data'=>'Немає підтверджених даних','after_analysis'=>'Після аналізу URL','select_project'=>'Виберіть проєкт','logout'=>'Вийти'],
   'en'=>['no_analysis'=>'No verified analysis yet','no_projects'=>'No projects yet.','projects'=>'Projects','added'=>'Added','status'=>'Status','open'=>'Open reports','site'=>'Website','add_site'=>'Add website','domain'=>'Website domain','create'=>'Create project','projects_count'=>'Projects','on_page'=>'On this page','analyses'=>'SEO analyses','no_data'=>'No verified data','after_analysis'=>'After URL analysis','select_project'=>'Select a project','logout'=>'Sign out'],
  ];
  $d=$dictionary[$locale];$archiveLabel=['ru'=>'Архивировать','uk'=>'Архівувати','en'=>'Archive'][$locale];$archiveConfirm=['ru'=>'Архивировать проект? Он исчезнет из рабочих списков, но история будет сохранена.','uk'=>'Архівувати проєкт? Він зникне з робочих списків, але історія буде збережена.','en'=>'Archive this project? It will leave working lists while history is retained.'][$locale];$items='';$options='';$validProjects=[];$seenProjectIds=[];
  foreach($projects as $p){
   if(!is_array($p)||!isset($p['id'],$p['hostname'])||!is_scalar($p['id'])||!preg_match('/^[1-9][0-9]*$/D',(string)$p['id'])||!is_string($p['hostname'])||$p['hostname']==='')continue;
   $id=filter_var((string)$p['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false||isset($seenProjectIds[$id]))continue;
   $seenProjectIds[$id]=true;$hostname=$p['hostname'];$validProjects[]=$p;
   $options.='<option value="'.$id.'">'.$e($hostname).'</option>';
   $href='/aivisiory/seo-reports?'.$e(http_build_query(['project_id'=>$id,'lang'=>$locale]));
   $archive='';
   if(in_array($role,['owner','admin'],true)){
    $archive='<details class="archive-project"><summary>'.$e($archiveLabel).'</summary>'
     .'<form method="post" action="/aivisiory/project-archive" class="inline-project-action">'
     .'<input type="hidden" name="lang" value="'.$e($locale).'"><input type="hidden" name="csrf" value="'.$e($csrf).'">'
     .'<input type="hidden" name="project_id" value="'.$id.'"><label><input type="checkbox" required> '.$e($archiveConfirm).'</label>'
     .'<button type="submit">'.$e($archiveLabel).' '.$e($hostname).'</button></form></details>';
   }
   $statusText=!empty($p['analysis_count'])?$d['analyses'].' · '.(int)$p['analysis_count']:$d['no_analysis'];
   $items.='<tr data-row-id="'.$id.'"><td><a href="/aivisiory/dashboard?lang='.$locale.'&amp;project_id='.$id.'">'.$e($hostname).'</a></td><td>'.$e((string)($p['created_at']??'—')).'</td><td>'.(int)($p['url_count']??0).'</td><td>'.CheckScore::badge($p,$locale,true).'</td><td><span class="status">'.$e($statusText).'</span></td><td><a href="'.$href.'">'.$e($d['open']).'</a>'.$archive.'</td></tr>';
  }
  $headings=['site'=>$d['site'],'added'=>$d['added'],'urls'=>'URL','score'=>'HTML / 100','checks'=>$d['analyses'],
   'action'=>['ru'=>'Действия','uk'=>'Дії','en'=>'Actions'][$locale]];
  if(isset($scope['grid'])){
   $hint=['ru'=>'Домен или дата добавления','uk'=>'Домен або дата додавання','en'=>'Domain or date added'][$locale];
   $table=$scope['grid']->liveTable(['lang'=>$locale],(int)$scope['total'],$d['projects'],$headings,$items,$d['no_projects'],$hint);
  }else{
   $table='<div class="table-scroll" tabindex="0" role="region" aria-label="'.$e($d['projects']).'"><table><thead><tr>';
   foreach($headings as $label)$table.='<th scope="col">'.$e($label).'</th>';
   $table.='</tr></thead><tbody>'.($items?:'<tr><td colspan="6">'.$e($d['no_projects']).'</td></tr>').'</tbody></table></div>';
  }
  return [$d,$validProjects,$options,$table,$seenProjectIds];
 }

 public static function projectFragment(array $scope,string $locale,string $role,string $csrf):string {
  return self::projectRows($scope['rows'],$locale,$role,$csrf,$scope)[3];
 }

 public static function render(array $projects,string $email,string $role,string $csrf,string $locale='ru',int $requestedProjectId=0,array $recentReports=[],string $reportUrl="",string $reportStatus="all",int $reportTotal=0,int $reportPage=1,int $reportPages=1,string $reportFrom="",string $reportTo="",string $reportSort="newest",array $scope=[]):string {
  $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $locale=DashboardLocalization::locale($locale);
  [$d,$validProjects,$options,$table,$seenProjectIds]=self::projectRows($projects,$locale,$role,$csrf,$scope);
  $productText=[
   'en'=>['spaces'=>'Workspaces','optimizer'=>'AI Page Optimizer','competitors'=>'Competitor intelligence','results'=>'Results & monitoring'],
   'ru'=>['spaces'=>'Рабочие разделы','optimizer'=>'AI-оптимизатор страниц','competitors'=>'Анализ конкурентов','results'=>'Результаты и мониторинг'],
   'uk'=>['spaces'=>'Робочі розділи','optimizer'=>'AI-оптимізатор сторінок','competitors'=>'Аналіз конкурентів','results'=>'Результати й моніторинг'],
  ][$locale];
  $reportLinks='';foreach($validProjects as $p){$reportLinks.='<li><a href="/aivisiory/seo-reports?'.$e(http_build_query(['project_id'=>(int)$p['id'],'lang'=>in_array($locale,['en','ru','uk'],true)?$locale:'en'])).'">'.$e($p['hostname']).'</a></li>'; }
  $workflowLabel=['ru'=>'Добавить URL, выполнить локальный анализ и открыть сохранённые рекомендации','uk'=>'Додати URL, виконати локальний аналіз і відкрити збережені рекомендації','en'=>'Add URLs, run local analysis and reopen saved recommendations'][$locale];
  $reportSection='<section class="panel"><h2>'.$e($locale==='ru'?'SEO-отчёты и рекомендации':($locale==='uk'?'SEO-звіти та рекомендації':'SEO reports and recommendations')).'</h2><p>'.$e($locale==='ru'?'Откройте сохранённые отчёты проекта и отслеживайте выполнение рекомендаций.':($locale==='uk'?'Відкрийте збережені звіти проєкту та відстежуйте виконання рекомендацій.':'Open saved project reports and track recommendation progress.')).'</p>'.($reportLinks!==''?'<ul>'.$reportLinks.'</ul>':'<p>—</p>').'</section>';
  $welcome=isset($scope['explicit_project'])&&!$scope['explicit_project'];
  $selectedId=$welcome?0:($requestedProjectId>0 && isset($seenProjectIds[$requestedProjectId])?$requestedProjectId:($validProjects!==[]?(int)$validProjects[0]['id']:0));
  $projectQuery=$selectedId>0?'?'.http_build_query(['project_id'=>$selectedId,'lang'=>$locale]):'?'.http_build_query(['lang'=>$locale]);
  $explicit=(int)($scope['explicit_project']??$requestedProjectId);
  $firstId=$explicit>0 && $explicit===$selectedId?$explicit:0;
  // Only an explicitly chosen, accessible project can bypass the project picker.
  $workflowLink='/aivisiory/analysis-workspace?'.http_build_query(['lang'=>$locale]+($firstId?['project_id'=>$firstId]:[]));
  $workspaceNav='<nav class="workspace-nav" aria-label="'.$e($productText['spaces']).'"><strong>'.$e($productText['spaces']).'</strong><a href="#service-history">'.(['ru'=>'Мои отчёты','en'=>'My reports','uk'=>'Мої звіти'][$locale]).'</a><a href="#recent-reports">'.(['ru'=>'История SEO','en'=>'SEO history','uk'=>'Історія SEO'][$locale]).'</a><a href="'.$e($workflowLink).'">'.$e($productText['optimizer']).'</a><a href="/aivisiory/project-seo-comparison'.$e($projectQuery).'">'.$e($productText['competitors']).'</a><a href="/aivisiory/seo-reports'.$e($projectQuery).'">'.$e($productText['results']).'</a>';
  if ($selectedId) {
   $planLabel=['ru'=>'SEO-план проекта','en'=>'Project SEO plan','uk'=>'SEO-план проєкту'][$locale];
   $workspaceNav.='<a id="project-plan" href="/aivisiory/seo-action-workspace'.$e($projectQuery).'&amp;plan=1">'.$planLabel.'</a>';
   $compareLabel=['ru'=>'Изменения по страницам','uk'=>'Зміни за сторінками','en'=>'Changes by page'][$locale];
   $workspaceNav.='<a id="project-progress-link" href="/aivisiory/seo-action-workspace'.$e($projectQuery).'&amp;progress=1">'.$compareLabel.'</a>';
  }
  $workspaceNav.='</nav>';
  if(isset($scope['all_options'])){
   $options='';
   foreach($scope['all_options'] as $opt)$options.='<option value="'.(int)$opt['id'].'">'.$e($opt['hostname']).'</option>';
  }
  $manualOptions='<option value="" disabled selected>'.$e($d['select_project']).'</option>'.$options;
  if($selectedId>0){$options=str_replace('<option value="'.$selectedId.'">','<option value="'.$selectedId.'" selected>',$options);}
  $options='<option value="" disabled'.($selectedId===0?' selected':'').'>'.$e($d['select_project']).'</option>'.$options;
  $disabled=($scope['all_options']??$validProjects)===[]?' disabled':'';
  $title=$locale==='en'?'Your projects':($locale==='uk'?'Ваші проєкти':'Ваши проекты');$desc=$locale==='en'?'Select a project to view its saved URLs, analyses and reports.':($locale==='uk'?'Виберіть проєкт, щоб переглянути його URL, аналізи й звіти.':'Выберите проект, чтобы посмотреть его URL, анализы и отчёты.');
  $crumbs=Breadcrumbs::render([Breadcrumbs::home($locale),['label'=>$locale==='en'?'Dashboard':($locale==='uk'?'Панель':'Личный кабинет')]],$locale);
  $switcher='<form method="get" action="/aivisiory/dashboard" class="project-switcher" id="projects" tabindex="-1" autocomplete="off"><input type="hidden" name="lang" value="'.$e($locale).'"><label for="active-project">'.$e($d['select_project']).'</label><select id="active-project" name="project_id"'.$disabled.' data-project-count="'.(int)($scope['total']??count($validProjects)).'">'.$options.'</select><button type="submit"'.$disabled.'>'.$e($locale==='en'?'Select':($locale==='uk'?'Обрати':'Выбрать')).'</button></form>';
  $publicLang=$locale==='uk'?'ua':$locale;
  $dashboardLabel=['en'=>'Dashboard','ru'=>'Личный кабинет','uk'=>'Особистий кабінет'][$locale];
  $languageLabel=['en'=>'Language','ru'=>'Язык','uk'=>'Мова'][$locale];
  $localeNav='<nav aria-label="'.$languageLabel.'" class="locale-switch">';
  $serviceQuery=$scope['history']['query']??[];
  $seo=[];
  if($reportUrl!=='')$seo['report_url']=$reportUrl;
  if($reportStatus!=='all')$seo['report_status']=$reportStatus;
  if($reportFrom!=='')$seo['report_from']=$reportFrom;
  if($reportTo!=='')$seo['report_to']=$reportTo;
  if($reportSort!=='newest')$seo['report_sort']=$reportSort;
  if($reportPage>1)$seo['report_page']=$reportPage;
  $search=$scope['search']??[];
  $queueQuery=$scope['overview']['query']??[];
  if($firstId&&isset($scope['overview'])){
   $scope['overview']['keep']=$seo+$serviceQuery;
   if(($scope['report_blocks']??1)>1)$scope['overview']['keep']['report_blocks']=$scope['report_blocks'];
   if($search)$scope['overview']['keep']+=['project_search'=>$search['term'],'search_page'=>$search['number']];
  }
  $finder=$selectedId?self::projectSearch($search,$locale,['project_id'=>$selectedId]+$seo+$serviceQuery):'';
  foreach(['ru'=>'RU','uk'=>'UA','en'=>'EN'] as $code=>$label){
   $query=['lang'=>$code]+$serviceQuery+$seo+$queueQuery;
   if($search)$query+=['project_search'=>$search['term'],'search_page'=>$search['number']];
   if($selectedId)$query['project_id']=$selectedId;
   $localeNav.='<a href="/aivisiory/dashboard?'.$e(http_build_query($query)).'" lang="'.$code.'"'.($code===$locale?' aria-current="page"':'').'>'.$label.'</a>';
  }
  $localeNav.='</nav>';
  $paging='';
  $projectPage=$scope['page']??1;
  $projectPages=$scope['pages']??1;
  if(!isset($scope['grid'])&&$projectPages>1){
   $paging='<nav class="project-pages" aria-label="'.$e($d['projects']).'">';
   foreach([-1,0,1] as $offset){
    $target=$projectPage+$offset;
    if($target<1||$target>$projectPages)continue;
    if(!$offset){$paging.='<span aria-current="page">'.$projectPage.' / '.$projectPages.'</span>';continue;}
    $label=$offset<0?['en'=>'Previous projects','ru'=>'Предыдущие проекты','uk'=>'Попередні проєкти']:['en'=>'Next projects','ru'=>'Следующие проекты','uk'=>'Наступні проєкти'];
    $paging.='<a href="/aivisiory/dashboard?lang='.$locale.'&amp;project_page='.$target.'#projects">'.$label[$locale].'</a>';
   }
   $paging.='</nav>';
  }
  $selected=[];
  foreach($validProjects as $project)if((int)$project['id']===$selectedId)$selected=$project;
  $name=$e($selected['hostname']??$d['no_projects']);
  $analyses=isset($selected['analysis_count'])?(int)$selected['analysis_count']:'—';
  $urls=isset($selected['url_count'])?(int)$selected['url_count']:'—';
  $urlLabel=['en'=>'Project URLs','ru'=>'URL проекта','uk'=>'URL проєкту'][$locale];
  $totalLabel=['en'=>'Available to you','ru'=>'Доступно вам','uk'=>'Доступно вам'][$locale];
  $skip=['en'=>'Skip to reports','ru'=>'Перейти к отчётам','uk'=>'Перейти до звітів'][$locale];
  $rail=\AIVisiory\Navigation\ClientRail::html('home',$locale,$firstId,$selected['hostname']??'',in_array($role,['owner','admin','member'],true));
  if(count($scope['all_options']??$validProjects)<2&&!$search)$finder='';
  $today=Today::render($locale,$firstId,$scope,(int)$urls,in_array($role,['owner','admin','member'],true));
  if($firstId){
   $title=$selected['hostname'];
   $desc=['ru'=>'Здесь видны результаты проверок сайта и задачи, с которых стоит начать.','uk'=>'Тут зібрано результати перевірок сайту й першочергові завдання.','en'=>'Review site checks and see which task to tackle first.'][$locale];
  }
  $quick=$firstId?'<a class="go-audit" href="'.$e($workflowLink).'#project-audit">'.['ru'=>'Открыть аудит','uk'=>'Відкрити аудит','en'=>'Open audit'][$locale].' <span aria-hidden="true">→</span></a>':'';
  $forms=in_array($role,['owner','admin','member'],true)?'<section id="create-site" tabindex="-1" class="panel"><h2>'.$e($d['add_site']).'</h2><form class="create-project" method="post" action="/aivisiory/project-create"><input type="hidden" name="lang" value="'.$e($locale).'"><input type="hidden" name="csrf" value="'.$e($csrf).'"><label for="hostname">'.$e($d['domain']).'</label><input id="hostname" name="hostname" type="text" maxlength="253" placeholder="example.com" autocomplete="url" required><button type="submit">'.$e($d['create']).'</button>'.\AIVisiory\Google\ProjectReports::createButton($locale).'</form><p>Один сайт — один проект. Создание проекта не списывает средства.</p></section>':'';
  $pageAssets=$firstId&&isset($scope['overview'])?
    '<link rel="stylesheet" href="/aivisiory/assets/css/project-pages.css"><script defer src="/aivisiory/assets/js/project-pages.js"></script>':'';
  $html='<!doctype html><html lang="'.$e($locale).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.\AIVisiory\Ui\CabinetAssets::preload($locale).'<title>AIVisiory — '.$e($title).'</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><link rel="stylesheet" href="/aivisiory/assets/css/cabinet.css"><script src="/aivisiory/assets/js/cabinet.js" defer></script>'.\AIVisiory\Account\SessionTabs::script('',$role).'<link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script><link rel="stylesheet" href="/aivisiory/assets/css/grid.css">'.$pageAssets.'</head><body class="client-dashboard"><a class="skip-reports" href="#recent-reports">'.$skip.'</a>'.$rail.'<header class="top"><a class="brand" href="/aivisiory/'.$publicLang.'/">AIVisiory<span>.com</span></a>'.\AIVisiory\Account\CabinetMenu::render($scope['account']??[],$locale,$role,$csrf,$firstId).'</header><main class="shell"><header class="cr-picker">'.$switcher.$finder.'</header><div class="cr-tools">'.$crumbs.$localeNav.'</div>';
  if ($welcome) {
   [$hero,$intro,$cta,$features]=match($locale){
    'ru'=>['Что мешает сайту расти в поиске?','AIVisiory помогает проверить страницы, найти потери трафика и составить план исправлений. Выберите сайт сверху или добавьте новый проект.','Добавить проект',['Аудит страниц'=>'Проверьте заголовки, описания, доступность и разметку.','Поиск и ИИ'=>'Изучите поисковые запросы, видимость в ИИ и данные GSC и GA4 после подключения.','План работ'=>'Распределите задачи по приоритету, задайте сроки и проверьте результат.']],
    'uk'=>['Що заважає сайту зростати в пошуку?','AIVisiory допомагає перевірити сторінки, знайти втрати трафіку й скласти план виправлень. Виберіть сайт угорі або додайте проєкт.','Додати проєкт',['Аудит сторінок'=>'Перевірте заголовки, описи, доступність і розмітку.','Пошук і ШІ'=>'Дослідіть запити, видимість у ШІ й дані GSC та GA4 після підключення.','План робіт'=>'Визначте пріоритети, терміни та перевірте результат.']],
    default=>['What is holding your site back in search?','AIVisiory helps you check pages, spot traffic drops and plan fixes. Choose a site above or add a project.','Add project',['Page audits'=>'Check headings, descriptions, availability and markup.','Search and AI'=>'Explore queries, AI visibility and data from connected GSC and GA4 accounts.','Action plan'=>'Set priorities and deadlines, then verify your fixes.']]
   };
   $html=str_replace('class="skip-reports" href="#recent-reports"','class="skip-reports" href="#projects"',$html);
   $html.='<section class="start-project" id="recent-reports"><h1>'.$hero.'</h1><p>' .$intro.'</p>';
   if($forms!=='')$html.='<a class="go-audit" href="#create-site">＋ '.$cta.'</a>';
   $html.='</section>'.$today.'<div class="start-features">';
   foreach($features as $label=>$text)$html.='<section class="panel"><h2>'.$label.'</h2><p>'.$text.'</p></section>';
   $html.='</div>'.DashboardLocalization::translate($forms,$locale);
  } else {
  $html.='<div class="cr-lead"><div class="intro"><p class="eyebrow">'.$dashboardLabel.'</p><h1>'.$e($title).'</h1><p>'.$e($desc).'</p></div>'.$quick.'</div>'.($firstId&&isset($scope['overview'])?ProjectOverview::render($scope,$selected,$locale):'').$today.self::traffic($scope['traffic_alerts']??[],$selectedId,$locale,isset($scope['sources'])).'<div class="summary" data-observations="'.$e(json_encode($scope['snapshot']??[],JSON_THROW_ON_ERROR)).'"><section class="metric"><span>'.$e($d['projects_count']).'</span><strong>'.(int)($scope['total']??count($validProjects)).'</strong><small>'.$totalLabel.'</small></section><section class="metric"><span>'.$e($d['analyses']).'</span><strong>'.$analyses.'</strong><small>'.$name.'</small></section><section class="metric"><span>'.$urlLabel.'</span><strong>'.$urls.'</strong><small>'.$name.'</small></section></div>'.'<p class="project-grade">HTML · '.CheckScore::badge($selected,$locale,true).'</p>'.$workspaceNav;
  if($firstId&&isset($scope['overview']))$html.=ProjectOverview::highlights($scope['overview'],$firstId,$locale);
  $html.=self::services($scope['services']??[],$selectedId,$locale,$scope['history']??[],$seo);
  $html.=RecentReports::render($recentReports,$selectedId,$locale,$reportUrl,$reportStatus,$reportTotal,$reportPage,$reportPages,$reportFrom,$reportTo,$reportSort,$serviceQuery,$scope['report_blocks']??1);

  $forms.='<section class="panel"><h2>Добавить URL в проект</h2><p>Вставьте список адресов, каждый с новой строки, или загрузите TXT/CSV/XLSX. Сначала проверьте список; сохранение не запускает анализ и не списывает деньги.</p><form method="post" action="/aivisiory/url-intake" enctype="multipart/form-data"><input type="hidden" name="csrf" value="'.$e($csrf).'"><label for="project_id">Проект</label><select id="project_id" name="project_id" autocomplete="off" required>'.$manualOptions.'</select><label for="urls">URL (по одному в строке)</label><textarea id="urls" name="urls" rows="5" placeholder="https://example.com/page"></textarea><label for="urlfile">TXT, CSV или XLSX</label><input id="urlfile" type="file" name="file" accept=".txt,.csv,.xlsx"><button type="submit"'.$disabled.' name="mode" value="preview">Проверить URL</button><button type="submit"'.$disabled.' name="mode" value="save">Сохранить проверенные URL</button></form><p>Предварительная цена и запуск анализа появятся после подключения проверенного расчёта стоимости.</p></section><section class="panel"><h2>Демо-расчёт стоимости</h2><p><strong>ДЕМО — не платёжное предложение.</strong> Расчёт по сохранённым URL. Изменить условные расходы можно в панели управления аккаунтом.</p><form method="post" action="/aivisiory/quote-preview"><input type="hidden" name="csrf" value="'.$e($csrf).'"><label for="quote-project">Проект</label><select id="quote-project" name="project_id" required>'.$options.'</select><fieldset><legend>Выберите сервисы</legend><label><input type="checkbox" name="services[]" value="page_seo" checked> SEO-анализ</label><label><input type="checkbox" name="services[]" value="technical_seo"> Техническое SEO</label><label><input type="checkbox" name="services[]" value="ai_page_analysis"> AI-анализ</label><label><input type="checkbox" name="services[]" value="pagespeed"> PageSpeed</label><label><input type="checkbox" name="services[]" value="keyword_recommendations"> Ключевые слова</label></fieldset><button type="submit"'.$disabled.'>Показать демо-расчёт (JSON)</button></form></section>';
  $html.=DashboardLocalization::translate($forms,$locale);
  $html.=DashboardLocalization::translate($reportSection.'<section class="panel"><h2>'.$e($locale==='ru'?'Локальный анализ страниц':($locale==='uk'?'Локальний аналіз сторінок':'Local page analysis')).'</h2><p><a href="'.$e($workflowLink).'">'.$e($workflowLabel).'</a></p></section>',$locale);
  }
  $more='<section class="panel"><h2>'.$e($d['projects']).'</h2>'.$paging.$table.'</section><p class="footnote">Данные проектов поступают из MySQL с проверкой принадлежности пользователю. Демо-показатели не используются.</p></main></body></html>';
  return $html.DashboardLocalization::translate($more,$locale);
 }
}
