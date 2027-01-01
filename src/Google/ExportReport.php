<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__.'/StandardExport.php';
require_once __DIR__.'/LinkSummary.php';

final class ExportReport
{
    public static function upload(string $host,string $lang,\PDO $db,int $tenant,int $user,int $project): void
    {
        $gscTable=array_key_exists('save_gsc_table',$_POST)||isset($_FILES['gsc_table']);
        if($gscTable||array_key_exists('save_ga_table',$_POST)||isset($_FILES['ga_table'])){
            $status='invalid';
            $field=$gscTable?'gsc_table':'ga_table';
            $file=$_FILES[$field]??[];
            if(($_POST['save_'.$field]??null)==='1'&&!array_diff(array_keys($_POST),['csrf','export_key','save_'.$field])
                &&is_string($_POST['export_key']??null)&&array_keys($_FILES)===[$field]
                &&($file['error']??null)===UPLOAD_ERR_OK&&$file['size']<=2097152&&is_uploaded_file($file['tmp_name'])){
                require_once __DIR__.($gscTable?'/GscTable.php':'/GaTable.php');
                try{
                    $table=$gscTable?GscTable::parse($file['tmp_name'],$host):GaTable::parse(file_get_contents($file['tmp_name']),$host);
                    $result=$table->save($db,$tenant,$user,$project,$lang,$_POST['export_key']);
                    $query=http_build_query(['project_id'=>$project,'lang'=>$lang,'service_report_id'=>$result['report_id']]);
                    header('Location: /aivisiory/analysis-workspace?'.$query.'#detail_rows',true,303);
                    return;
                }catch(EmptyGaExport $e){
                    http_response_code(422);
                    self::render([$e->source=>false],$host,$lang,false,$project,emptyGa:[$e->source=>$e->period]);
                    return;
                }catch(\InvalidArgumentException|\DomainException $e){
                    $status=$field;
                }catch(\RuntimeException $e){
                    if($e->getMessage()!=='LOCAL_ANALYSIS_RATE_LIMIT')throw $e;
                    $status='limited';
                }
            }
            http_response_code($status==='limited'?429:422);
            self::render([],$host,$lang,false,$project,[],$status);
            return;
        }
        $reports=[];
        $emptyGa=[];
        $missingDates=false;
        if (isset($_POST['link_import'])) {
            require_once __DIR__.'/LinkingPages.php';
            try {
                if ($_POST['link_import']!=='1' || array_diff(array_keys($_FILES),['latest','sample']))
                    throw new \InvalidArgumentException();
                $files=[];
                foreach ($_FILES as $file) {
                    if ($file['error']===UPLOAD_ERR_NO_FILE) continue;
                    if ($file['error']!==UPLOAD_ERR_OK || $file['size']>2097152 || !is_uploaded_file($file['tmp_name']))
                        throw new \InvalidArgumentException();
                    $files[]=['name'=>$file['name'],'text'=>file_get_contents($file['tmp_name'])];
                }
                $reports['links']=LinkingPages::parse($files,$host);
            } catch (\InvalidArgumentException $error) {
                $reports['links']=false;
            }
        } else foreach (['gsc','ga4','landing'] as $source) {
            $file=$_FILES[$source]??null;
            if (!$file || $file['error']===UPLOAD_ERR_NO_FILE) continue;
            try {
                if ($file['error']!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) ||
                    $file['size']>2097152) throw new \InvalidArgumentException();
                $reports[$source]=$source==='gsc'?StandardExport::search($file['tmp_name'],$host):
                    ($source==='landing'?StandardExport::landing(file_get_contents($file['tmp_name']),$host):
                    StandardExport::ga4(file_get_contents($file['tmp_name']),$host));
            } catch (\InvalidArgumentException $error) {
                $reports[$source]=false;
                if ($error instanceof EmptyGaExport) $emptyGa[$source]=$error->period;
                if ($source==='gsc' && $error->getMessage()===StandardExport::MISSING_DATES) $missingDates=true;
            }
        }
        if(!empty($reports['gsc'])&&isset($_POST['search_edit'])){
            require_once __DIR__.'/PageSearchChange.php';
            $reports['gsc']['change']=PageSearchChange::preview($reports['gsc'],$_POST['search_edit'],$_POST['search_window']??'7');
        }
        $saved=[];
        $status=null;
        $saveSearch=isset($_POST['save_search']);
        $confirmPageDays=array_key_exists('confirm_page_days',$_POST);
        $saveGa=isset($_POST['save_ga4']);
        $saveConversion=isset($_POST['save_conversion']);
        $saveSources=array_key_exists('save_link_sources',$_POST);
        $saveLinks=isset($_POST['save_links'])||$saveSources;
        if ($saveSearch || $saveGa || $saveConversion || $saveLinks || $confirmPageDays) {

            if ($confirmPageDays && (!$saveSearch || $_POST['confirm_page_days']!=='1')) {
                $status='page_days';
            } elseif (($saveLinks && (empty($reports['links'])||($_POST['save_links']??'1')!=='1')) ||
                ($saveSources && ($_POST['save_link_sources']!=='1'||$saveSearch||$saveGa||$saveConversion)) ||
                ($saveSearch && ($_POST['save_search']!=='1' || empty($reports['gsc']))) ||
                ($saveGa && ($_POST['save_ga4']!=='1' || empty($reports['ga4']))) ||
                ($saveConversion && ($_POST['save_conversion']!=='1' || empty($reports['landing']) || empty($reports['gsc']))) ||
                !is_string($_POST['export_key']??null)) {
                $status='invalid';
            } else {
                require_once __DIR__.'/SearchExportHistory.php';
                try {
                    $saved=SearchExportHistory::save($db,$tenant,$user,$project,$host,$lang,
                        $saveSearch?$reports['gsc']:null,$_POST['export_key'],$saveGa?$reports['ga4']:null,
                        $saveConversion?['search'=>$reports['gsc'],'landing'=>$reports['landing']]:null,
                        $saveLinks?$reports['links']:null,$confirmPageDays,$saveSources);
                    if($saveSources){
                        $query=http_build_query(['project_id'=>$project,'lang'=>$lang,'service_report_id'=>$saved[0]['id']]);
                        header('Location: /aivisiory/analysis-workspace?'.$query.'#hosts_rows',true,303);
                        return;
                    }
                } catch (\InvalidArgumentException|\DomainException $e) {
                    $status=match($e->getMessage()){
                        SearchExportScope::FILTERED=>'filtered',
                        SearchExportScope::UNREGISTERED=>'unregistered',
                        SearchExportScope::MIXED=>'mixed',
                        ConfirmedPageDays::INVALID=>'page_days',
                        default=>'failed'
                    };
                } catch (\RuntimeException $e) {
                    if ($e->getMessage()!=='LOCAL_ANALYSIS_RATE_LIMIT') throw $e;
                    $status='limited';
                }
            }
        }
        if ($status==='limited') http_response_code(429);
        elseif ($status || !array_filter($reports)) http_response_code(422);
        self::render($reports,$host,$lang,false,$project,$saved,$status,$missingDates,
            ($_POST['full_link_preview']??'')==='1',($_POST['full_gsc_preview']??'')==='1',$emptyGa);
    }

    public static function render(array $reports,string $host,string $lang,bool $offline=false,
        int $project=0,array $saved=[],?string $status=null,bool $missingDates=false,bool $fullLinks=false,bool $fullSearch=false,
        array $emptyGa=[]): void
    {
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $n=static fn($v,$digits=0)=>number_format($v,$digits,$lang==='en'?'.':','," ");
        $links=$reports['links']??null;
        $linkMode=array_key_exists('links',$reports);
        $linkTitle=$t('Внешние ссылки','Зовнішні посилання','External links');
        $title=$linkMode?$linkTitle:$t('Статистика проекта','Статистика проєкту','Project statistics');
        $css=__DIR__.'/../../public/assets/css/google-export.css';
        $search=$reports['gsc']??null;
        $landing=$reports['landing']??null;
        $ga=$reports['ga4']??null;
        $months=$t(
            ['января','февраля','марта','апреля','мая','июня','июля','августа','сентября','октября','ноября','декабря'],
            ['січня','лютого','березня','квітня','травня','червня','липня','серпня','вересня','жовтня','листопада','грудня'],
            ['January','February','March','April','May','June','July','August','September','October','November','December']
        );
        $dateText=static function(string $iso) use ($months,$t):string {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$iso,$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) return '—';
            $year=$m[1];$month=$months[(int)$m[2]-1];$day=(int)$m[3];
            return $t("$day $month $year г.","$day $month $year р.","$month $day, $year");
        };
        $date=static fn(string $iso)=>'<time datetime="'.$e($iso).'">'.$e($dateText($iso)).'</time>';
        $period=static fn($r)=>$date($r['start']).($r['start']===$r['end']?'':' — '.$date($r['end']));
        $samePeriod=static fn($a,$b)=>$a['start']===$b['start'] && $a['end']===$b['end'];
        $card=static function($name,$value) use ($e) {
            echo '<div><span>'.$e($name).'</span><strong>'.$e($value).'</strong></div>';
        };
        $clickLabel=$t('Клики','Кліки','Clicks');
        $impressionLabel=$t('Показы','Покази','Impressions');
        $positionLabel=$t('Позиция','Позиція','Position');
        $limitSearch=!$offline&&$project>0&&!$fullSearch;
        $table=static function($label,$rows,bool $daily=false) use ($e,$n,$clickLabel,$impressionLabel,$positionLabel,$dateText,$limitSearch) {
            echo '<div class="scroll" tabindex="0"><table><thead><tr>';
            foreach ([$label,$impressionLabel,$clickLabel,'CTR',$positionLabel] as $head) echo '<th>'.$e($head).'</th>';
            echo '</tr></thead><tbody>';
            foreach ($limitSearch?array_slice($rows,0,20,true):$rows as $key=>$r) {
                // Keep raw ISO values copyable in the daily data table.
                $attributes=$daily?' title="'.$e($dateText($key)).'" aria-label="'.$e($dateText($key)).'"':'';
                echo '<tr><td'.$attributes.'>'.$e($r['query']??$key).'</td><td>'.$n($r['impressions']).'</td><td>'.$n($r['clicks']).'</td><td>'.
                    ($r['impressions']?$n(100*$r['clicks']/$r['impressions'],2).'%':'—').'</td><td>'.
                    ($r['position']===null?'—':$n($r['position'],2)).'</td></tr>';
            }
            echo '</tbody></table></div>';
        };
?>
<!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?> · <?=$e($host)?></title>
<?php if ($offline): ?><style><?=file_get_contents($css)?></style>
<?php else: ?>
<link rel="stylesheet" href="/aivisiory/assets/css/cabinet.css">
<link rel="stylesheet" href="/aivisiory/assets/css/vision.css">
<script defer src="/aivisiory/assets/js/vision.js"></script>
<link rel="stylesheet" href="/aivisiory/assets/css/google-export.css?v=<?=substr(hash_file('sha256',$css),0,12)?>"><?php endif ?>
</head><body><?php
if (!$offline && $project>0) {
    require_once __DIR__.'/../Navigation/ClientRail.php';
    echo \AIVisiory\Navigation\ClientRail::html('audit',$lang,$project,$host);
}
?><main class="ge-main"><header><b>AIVisiory.com</b> / <?=$title?></header><h1><?=$e($host)?></h1>
<p class="page-purpose"><?=$linkMode?$t('Какие сайты ссылаются на проект по данным Search Console.','Які сайти посилаються на проєкт за даними Search Console.','Sites linking to the project according to Search Console.'):$t('Поисковый трафик и действия посетителей за выбранный период.','Пошуковий трафік і дії відвідувачів за вибраний період.','Search traffic and visitor activity for the selected period.')?></p>
<details class="av-help-note"><summary><?=$t('Что это и для чего','Що це й навіщо','About this report')?></summary>
<p><?=$linkMode?$e(LinkSummary::note($lang)):$t('Изучите дни снижения кликов и страницы без ключевых событий. Один клик не всегда приводит к одному сеансу.','Перевірте дні зниження кліків і сторінки без ключових подій. Один клік не завжди відповідає одному сеансу.','Review days when clicks fell and pages without key events. A click does not always correspond to one session.')?></p></details>
<nav class="ge-nav" aria-label="<?=$e($title)?>">
<?php if ($links): ?><a href="#ge-links"><?=$linkTitle?></a><?php endif ?>
<?php if ($linkMode && !$offline && $project): ?>
<a href="/aivisiory/analysis-workspace?project_id=<?=$project?>&amp;lang=<?=$e($lang)?>&amp;focus_service=backlinks#service-workbench"><?=$t('Проверить ссылки на страницу','Перевірити посилання на сторінку','Review links to a page')?> →</a>
<?php endif ?>
<?php if(!$offline&&$project&&($search['scope']['kind']??null)==='project'): ?>
<a href="/aivisiory/analysis-workspace?project_id=<?=$project?>&amp;lang=<?=$e($lang)?>#gsc-table"><?=$t('Поиск по вкладкам Search Console','Пошук за вкладками Search Console','Search all Search Console tabs')?> →</a>
<?php endif ?>
<?php if ($search): ?><a href="#ge-search">Search Console</a><?php endif ?>
<?php if(!$offline&&$project&&($ga||$landing)): ?>
<a href="/aivisiory/analysis-workspace?project_id=<?=$project?>&amp;lang=<?=$e($lang)?>#ga4-table"><?=$t('Поиск по всем строкам GA4','Пошук за всіма рядками GA4','Search all GA4 rows')?> →</a>
<?php endif ?>
<?php if ($landing): ?><a href="#conversion_opportunities"><?=$t('Целевые страницы','Цільові сторінки','Landing pages')?></a><?php endif ?>
<?php if ($ga): ?><a href="#ge-titles">GA4</a><?php endif ?>
<?php if ($search): ?><a href="#ge-queries"><?=$t('Запросы','Запити','Queries')?></a><a href="#decline_detection"><?=$t('Снижения кликов','Зниження кліків','Click drops')?></a><?php endif ?>
</nav>
<?php if ($saved): ?>
<section id="search-history">
<h2><?=$t('Проверки в истории проекта','Перевірки в історії проєкту','Checks in project history')?></h2>
<p><?=$t('Откройте результат для просмотра, PDF или CSV. Исходные файлы не сохранены.','Відкрийте результат для перегляду, PDF або CSV. Вихідні файли не збережено.','Open a result to view it or export PDF or CSV. Source files were not saved.')?></p>
<?php if (($search['scope']['kind']??null)==='page' && in_array('decline_detection',array_column($saved,'service'),true)): ?>
<p data-confirmed-page-days="5"><?=$t(
    'P05 · Проверены клики за последние 5 дней выгрузки. Полноту данных и отсутствие семплирования подтвердил пользователь.',
    'P05 · Перевірено кліки за останні 5 днів експорту. Повноту даних і відсутність семплювання підтвердив користувач.',
    'P05 · Checked clicks for the last 5 days of the export. The user declared the data complete and unsampled.'
)?></p>
<?php endif ?>
<?php foreach ($saved as $item):
$name=\AIVisiory\ServiceWorkbench\Catalog::title($item['service'],$lang);
$href=\AIVisiory\ServiceWorkbench\Text::link($project,$lang,$item['id']).'#service-content'; ?>
<a class="item" data-check="<?=$e($item['service'])?>" href="<?=$e($href)?>"><span><?=$e($name)?></span><b>#<?=(int)$item['id']?> →</b></a>
<?php endforeach ?>
<a class="item" href="/aivisiory/analysis-workspace?project_id=<?=$project?>&amp;lang=<?=$e($lang)?>#<?=$linkMode?'gsc-external-links':'standard-google-export'?>"><?=$t('Начать новую проверку','Почати нову перевірку','Start a new check')?> →</a>
</section>
<?php else: ?>
<p><?=$t('Данные из файлов. Отчёт не сохраняется в истории.','Дані з файлів. Звіт не зберігається в історії.','File data. This report is not saved in history.')?></p>
<?php if ($status): ?>
<p role="alert"><?=match($status){
    'gsc_table'=>$t('Выберите ZIP Search Console для домена проекта. Нужен веб-поиск без дополнительных фильтров, с вкладками фильтров, дат, страниц и запросов.',
        'Виберіть ZIP Search Console для домену проєкту. Потрібен вебпошук без додаткових фільтрів із вкладками фільтрів, дат, сторінок і запитів.',
        'Choose the Search Console ZIP for this project domain. Use Web search without extra filters and include the filters, dates, pages and queries tabs.'),
    'ga_table'=>$t('Нужен CSV GA4 с заголовками или страницами входа. Проверьте домен, даты и названия столбцов.',
        'Потрібен CSV GA4 із заголовками або сторінками входу. Перевірте домен, дати й назви стовпців.',
        'Choose a GA4 page title or landing page CSV. Check the property domain, dates and column names.'),
    'page_days'=>$t(
        'Для P05 выберите сохранение Search Console. Нужен веб-поиск по одному точному URL без других фильтров и минимум 5 полных дней подряд. Исключите сегодняшний день по тихоокеанскому времени.',
        'Для P05 виберіть збереження Search Console. Потрібен вебпошук за однією точною URL-адресою без інших фільтрів і щонайменше 5 повних днів поспіль. Виключіть сьогоднішній день за тихоокеанським часом.',
        'To check P05, select Save Search Console. Use Web search for one exact URL with no extra filters and at least 5 consecutive complete days. Exclude today in Pacific time.'),
    'filtered'=>$t('Фильтры ограничивают выборку. Для сохранения выберите веб-поиск без дополнительных фильтров или укажите один точный URL.','Фільтри обмежують вибірку. Для збереження виберіть веб-пошук без додаткових фільтрів або вкажіть одну точну URL-адресу.','This export is filtered. To save it, use Web search with no extra filters or one exact URL.'),
    'mixed'=>$t('Для сравнения с GA4 нужен отчёт Search Console по всему проекту. Снимите отметку «Трафик без результата», чтобы сохранить отчёт страницы отдельно.','Для порівняння з GA4 потрібен звіт Search Console за всім проєктом. Зніміть позначку «Трафік без результату», щоб зберегти звіт сторінки окремо.','The GA4 comparison requires a project-wide Search Console report. Deselect the conversion comparison to save the page separately.'),
    'unregistered'=>$t('Сначала добавьте точный адрес из отчёта в проект, затем повторите импорт.','Спочатку додайте точну адресу зі звіту до проєкту, потім повторіть імпорт.','Add the exact URL from this report to the project, then retry the import.'),
    'invalid'=>$t('Проверьте файлы для выбранных источников.','Перевірте файли для вибраних джерел.','Check the files for the selected sources.'),
    'limited'=>$t('Достигнут лимит запусков. Повторите через 10 минут.','Досягнуто ліміту запусків. Повторіть через 10 хвилин.','Run limit reached. Retry in 10 minutes.'),
    default=>$t('Проверки не сохранены. Проверьте файл и повторите.','Перевірки не збережено. Перевірте файл і повторіть.','Checks were not saved. Check the file and retry.')
}?></p>
<?php endif; endif ?>
<?php if (!$reports && !$status): ?><p role="alert"><?=$t('Выберите файл до 2 МБ.','Виберіть файл до 2 МБ.','Choose a file up to 2 MB.')?></p><?php endif ?>
<?php foreach ($reports as $source=>$result) if (!$result): ?>
<?php if (isset($emptyGa[$source])): ?>
<p role="alert" data-empty-ga="<?=$e($source)?>"><strong>GA4 · <?=$source==='landing'
    ?$t('Целевые страницы','Цільові сторінки','Landing pages')
    :$t('Заголовки страниц','Заголовки сторінок','Page titles')?></strong> · <?=$period($emptyGa[$source])?><br>
<?=$t('В CSV есть заголовки, но нет строк данных. Проверьте даты и снимите фильтры в GA4.',
    'У CSV є заголовки, але немає рядків даних. Перевірте дати й зніміть фільтри в GA4.',
    'The CSV has headers but no data rows. Check the dates and clear the filters in GA4.')?><br>
<?php if ($source==='landing'): ?><?=$t('Найдите путь без домена и проверьте, есть ли в конце знак «/».',
    'Знайдіть шлях без домену й перевірте, чи є в кінці знак «/».',
    'Find the path without the domain and check whether it ends in a slash (/).')?><br><?php endif ?>
<?=$t('Повторите экспорт. Пустой файл не сохранён.','Повторіть експорт. Порожній файл не збережено.',
    'Export again. The empty file was not saved.')?></p>
<?php continue; endif ?>
<?php if ($source==='links'): ?>
<p id="ge-error" role="alert"><?=$t('Выберите один или два разных CSV из раздела «Ссылки» Search Console. Сохраните исходные имена файлов с доменом проекта. Размер каждого файла до 2 МБ.',
'Виберіть один або два різні CSV з розділу «Посилання» Search Console. Збережіть початкові назви файлів із доменом проєкту. Розмір кожного файлу до 2 МБ.',
'Choose one or two different CSVs from Links in Search Console. Keep the original filenames with the project domain. Limit each file to 2 MB.')?></p>
<?php elseif ($source==='gsc' && $missingDates): ?>
<p role="alert">Search Console · <?=$t('В таблице пропущены даты. Загрузите отчёт со всеми днями периода, включая дни без показов.','У таблиці пропущено дати. Завантажте звіт за всі дні періоду, включно з днями без показів.','Dates are missing. Upload a report covering every day in the period, including days without impressions.')?></p>
<?php else: ?>
<p role="alert"><?=$source==='gsc'?'Search Console':'GA4'?> · <?=$t('Проверьте домен, столбцы и размер файла до 2 МБ.','Перевірте домен, стовпці та розмір файлу до 2 МБ.','Check the domain, columns and 2 MB file limit.')?></p>
<?php endif ?>
<?php endif ?>
<?php if ($links):
$hostLabel=$t('Хосты','Хости','Hosts');
$sourceLabel=$t('Страницы со ссылками','Сторінки з посиланнями','Linking pages');
$crawlDates=array_filter($links['pages'],'is_string');
$limitPreview=!$offline&&!$fullLinks;
?>
<section id="ge-links" data-unique="<?=count($links['pages'])?>" data-hosts="<?=count($links['hosts'])?>" data-overlap="<?=$links['overlap']?>" data-dated="<?=$links['dated']?>">
<h2><?=$linkTitle?></h2>
<?php if ($crawlDates): ?>
<p><?=$t('Даты последнего сканирования','Дати останнього сканування','Last crawl dates')?> · <?=$period(['start'=>min($crawlDates),'end'=>max($crawlDates)])?></p>
<?php endif ?><div class="cards">
<?php
$card($sourceLabel,$n(count($links['pages'])));
$card($hostLabel,$n(count($links['hosts'])));
$card($t('В обоих файлах','В обох файлах','In both files'),$n($links['overlap']));
$card($t('С датой обхода','З датою обходу','With crawl date'),$n($links['dated']));
?></div>
<p><?=$e(LinkSummary::note($lang))?></p>
<?php if ($limitPreview&&count($links['pages'])>20): ?>
<p data-link-preview-limit="20"><?=$t(
    'Предпросмотр показывает до 20 строк в каждой таблице. Итоги рассчитаны по всем строкам. Чтобы найти нужный адрес, вернитесь к файлам и сохраните подробный отчёт.',
    'Попередній перегляд показує до 20 рядків у кожній таблиці. Підсумки охоплюють усі рядки. Щоб знайти потрібну адресу, поверніться до файлів і збережіть докладний звіт.',
    'The preview shows up to 20 rows per table. Totals include every row. To search all URLs, return to the upload form and save a detailed report.'
)?></p>
<?php endif ?>
<?php foreach (['hosts'=>[$hostLabel,$sourceLabel],'pages'=>[$sourceLabel,$t('Последнее сканирование','Останнє сканування','Last crawled')]] as $key=>[$label,$value]): ?>
<details <?=$key==='hosts'?'open':''?>><summary><?=$label?> · <?=$n(count($links[$key]))?></summary>
<div class="scroll" tabindex="0"><table><thead><tr><th><?=$label?></th><th><?=$value?></th></tr></thead><tbody>
<?php foreach (($limitPreview?array_slice($links[$key],0,20,true):$links[$key]) as $source=>$stat): ?>
<tr><td><?=$e($source)?></td><td><?=$key==='hosts'?$n($stat):($stat===null?'—':$date($stat))?></td></tr>
<?php endforeach ?>
</tbody></table></div></details>
<?php endforeach ?></section>
<?php endif ?>
<?php if ($ga && ($search || $landing) && !$samePeriod($ga,$search?:$landing)): ?>
<p role="alert"><?=$t('У источников разные периоды.','Джерела мають різні періоди.','The sources cover different periods.')?></p>
<?php endif ?>
<?php if ($search): ?>
<section id="ge-search"><h2>Search Console</h2><p><?=$period($search)?></p>
<?php $kind=$search['scope']['kind']??'unspecified';
if($limitSearch&&max(array_map(fn($k)=>count($search[$k]??[]),['pages','days','countries','devices','appearance','ctr_opportunities','ranking_opportunities','alerts']))>20): ?>
<p data-gsc-preview-limit="20"><?=$t(
    'В каждой таблице и списке показано до 20 строк. Итоги и количество строк рассчитаны по всей выгрузке. Полный предпросмотр можно выбрать при загрузке ZIP.',
    'У кожній таблиці та списку показано до 20 рядків. Підсумки й кількість рядків обчислено за всім експортом. Повний перегляд можна вибрати під час завантаження ZIP.',
    'Each table and list shows up to 20 rows. Totals and row counts cover the entire export. Select full preview at upload to see every row.'
)?></p>
<?php endif ?>
<p class="ge-scope" data-gsc-scope="<?=$e($kind)?>"><?php
echo match($kind){
    'page'=>$t('Фильтр по странице. Дни и запросы относятся к этому URL.','Фільтр за сторінкою. Дні та запити належать цій URL-адресі.','Page filter. Days and queries are scoped to this URL.').' <b>'.$e($search['scope']['url']).'</b>',
    'filtered'=>$t('Ограниченная выборка. Доступен только просмотр. Проверьте фильтры и итоговые значения в Search Console.','Обмежена вибірка. Доступний лише перегляд. Перевірте фільтри та підсумки в Search Console.','Filtered sample. Preview only. Check filters and totals in Search Console.'),
    'project'=>$t('Веб-поиск по проекту. Дневные итоги не показывают динамику отдельной страницы.','Веб-пошук за проєктом. Щоденні підсумки не показують динаміку окремої сторінки.','Project web search. Daily totals do not measure trends for individual pages.'),
    default=>$t('Сведения о фильтрах отсутствуют. Итоги файла не привязаны к отдельной странице.','Відомості про фільтри відсутні. Підсумки файлу не прив’язані до окремої сторінки.','No filter details. Totals are not attributed to an individual page.')
}; ?></p><div class="cards">
<?php
$card($clickLabel,$n($search['clicks']));
$card($impressionLabel,$n($search['impressions']));
$card('CTR',$n(100*$search['clicks']/$search['impressions'],2).'%');
$card('≈ '.$positionLabel,$n($search['position'],2));
?>
</div><p><?=$t('Итоги по датам. Средняя позиция взвешена по показам. Страницы и запросы показаны отдельно.','Підсумки за датами. Середня позиція зважена за показами. Сторінки та запити показано окремо.','Totals by date. Position is weighted by impressions. Pages and queries are separate reports.')?></p>
<?php if (!empty($search['change'])):
$change=$search['change'];$state=$change['state']; ?>
<aside class="ge-change" data-search-change="<?=$e($state)?>">
<h3><?=$t('До и после SEO-правки','До та після SEO-зміни','Before and after the SEO edit')?></h3>
<?php if($state==='scope'): ?>
<p role="alert"><?=$t('В Search Console выберите веб-поиск и фильтр «Точный URL» одной страницы без других фильтров.',
'У Search Console виберіть вебпошук і фільтр точної URL-адреси однієї сторінки без інших фільтрів.',
'Export web search results for one exact page URL with no other filters.')?></p>
<?php elseif($state==='invalid'): ?>
<p role="alert"><?=$t('Проверьте дату правки и длину периода.','Перевірте дату зміни й довжину періоду.','Check the edit date and period length.')?></p>
<?php else: ?>
<p><?=$e($change['url'])?><br><?=$t('День правки исключён','День зміни виключено','Edit day excluded')?> · <?=$date($change['day'])?></p>
<div class="cards"><?php foreach(['before'=>$t('До','До','Before'),'after'=>$t('После','Після','After')] as $side=>$label):
$part=$change[$side]; ?>
<div><b><?=$label?></b> · <?=$part['count']?> / <?=$change['width']?><br><?=$period($part)?>
<?php if($part['missing']): ?><br><?=$t('Нет полных данных','Немає повних даних','Missing or incomplete')?> ·
<?=$date($part['missing'][0])?><?=$part['missing'][0]===end($part['missing'])?'':' – '.$date(end($part['missing']))?>
<?php endif ?></div><?php endforeach ?></div>
<?php if($state==='incomplete'): ?>
<p role="status"><?=$t('Выгрузите указанные периоды целиком, когда появятся данные. Пропуски не засчитываются как нули.',
'Експортуйте вказані періоди повністю, коли з’являться дані. Пропуски не зараховуються як нулі.',
'Export both periods in full when data is available. Missing days are not counted as zero.')?></p>
<?php else: ?>
<div class="scroll" tabindex="0"><table><thead><tr><th><?=$t('Показатель','Показник','Metric')?></th>
<th><?=$t('До','До','Before')?></th><th><?=$t('После','Після','After')?></th><th><?=$t('Изменение','Зміна','Change')?></th></tr></thead><tbody>
<?php foreach(['clicks'=>$clickLabel,'impressions'=>$impressionLabel,'ctr'=>'CTR','average_position'=>$positionLabel] as $key=>$name): ?>
<tr><th scope="row"><?=$name?></th>
<?php foreach(['before','after','delta'] as $field):
$value=$change['metrics'][$key][$field];
$precision=in_array($key,['ctr','average_position'],true)?2:0;
$shown=$value===null?null:round($value*($key==='ctr'?100:1),$precision);
$suffix=$key!=='ctr'?'':($field==='delta'?$t(' п. п.',' в. п.',' pp'):'%'); ?>
<td><?=$shown===null?'—':(($field==='delta'&&$shown>0?'+':'').$n($shown,$precision).$suffix)?></td>
<?php endforeach ?></tr><?php endforeach ?></tbody></table></div>
<p><?=$t('Это сравнение данных поиска. Оно не доказывает, что изменение вызвано правкой. Без показов CTR и позиция не определены.',
'Це порівняння даних пошуку. Воно не доводить, що зміна спричинена правкою. Без показів CTR і позиція не визначені.',
'Search trends do not establish causation. CTR and position are undefined without impressions.')?></p>
<?php endif; endif ?></aside><?php endif ?>
<?php if (count($search['days'])>=2):
$values=array_column($search['days'],'clicks');
$max=max(1,max($values));$points=[];
foreach ($values as $i=>$value) {
    $points[]=round(600*$i/(count($values)-1),2).','.round(120-110*$value/$max,2);
}
$line=implode(' ',$points); ?>
<figure class="ge-plot">
<figcaption><?=$t('Клики по дням','Кліки за днями','Daily clicks')?> <span><?=$t('Максимум','Максимум','Peak')?> · <?=$n(max($values))?></span></figcaption>
<svg viewBox="0 0 600 120" preserveAspectRatio="none" aria-hidden="true">
<defs><linearGradient id="ge-fill" x2="0" y2="1"><stop stop-color="#6652e1" stop-opacity=".2"/><stop offset="100%" stop-color="#6652e1" stop-opacity=".025"/></linearGradient></defs>
<path d="M0 10H600M0 65H600M0 120H600" stroke="#e0e3f4" fill="none"/>
<polygon points="0,120 <?=$line?> 600,120" fill="url(#ge-fill)"/>
<polyline points="<?=$line?>" fill="none" stroke="#6552df" stroke-width="2.5" stroke-linejoin="round" vector-effect="non-scaling-stroke"/>
</svg>
<div><span><?=$date($search['start'])?></span><span><?=$date($search['end'])?></span></div>
</figure>
<?php endif ?>
<?php if(!empty($search['calendar_weeks'])): ?>
<div id="ge-calendar" class="ge-week">
<h3><?=$t('Две последние полные недели','Два останні повні тижні','Last two full weeks')?></h3>
<p><?=$t('С понедельника по воскресенье в выгрузке. Чем меньше номер позиции, тем выше результат.','З понеділка до неділі у файлі. Що менший номер позиції, то вищий результат.','Monday through Sunday within the export. A lower position number means a higher ranking.')?></p>
<?php [$a,$b]=$search['calendar_weeks']; ?>
<p><?=$period($a)?> → <?=$period($b)?></p>
<?php foreach (['clicks'=>$clickLabel,'impressions'=>$impressionLabel,'ctr'=>'CTR','position'=>'≈ '.$positionLabel] as $key=>$label):
    $format=static fn($v)=>$v===null?'—':$n($v,in_array($key,['ctr','position'],true)?2:0).($key==='ctr'?'%':'');
    $delta=$a[$key]===null||$b[$key]===null?null:$b[$key]-$a[$key];
    $precision=in_array($key,['ctr','position'],true)?2:0;
    $delta=$delta===null?null:round($delta,$precision);
    $bad=$delta!==null&&($key==='position'?$delta>0:$delta<0); ?>
<div class="item" data-metric="<?=$key?>"><span><?=$label?></span><span><?=$format($a[$key])?> → <?=$format($b[$key])?></span><b class="<?=$bad?'ge-fall':''?>"><?=$delta===null?'—':(($delta>0?'+':'').$n($delta,$precision).($key==='ctr'?$t(' п. п.',' в. п.',' pp'):''))?></b></div>
<?php endforeach ?></div>
<?php endif ?>
<?php if(isset($search['windows'])): ?>
<div class="ge-week">
<h3><?=$t('Первые и последние 7 дней','Перші й останні 7 днів','First and last 7 days')?></h3>
<p><?=$period($search['windows'][0])?> → <?=$period($search['windows'][1])?></p>
<?php foreach (['clicks'=>$clickLabel,'impressions'=>$impressionLabel] as $key=>$label):
$trend=$search['growth'][$key];?>
<div class="item"><span><?=$label?></span><span><?=$n($trend['first'])?> → <?=$n($trend['last'])?></span><b class="<?=($trend['percent_change']??0)<0?'ge-fall':''?>"><?=$trend['percent_change']===null?'—':$n($trend['percent_change'],2).'%'?></b></div>
<?php endforeach ?></div><?php endif ?>
<?php
$days=$search['days'];
krsort($days);
$pages=$search['pages'];
uasort($pages,static fn($a,$b)=>$b['impressions']<=>$a['impressions']);
foreach ([$t('По дням','За днями','Daily totals')=>$days,$t('Страницы','Сторінки','Pages')=>$pages] as $label=>$rows): ?>
<details><summary><?=$label?> · <?=count($rows)?></summary><?php $table($rows===$days?$t('Дата','Дата','Date'):'URL',$rows,$rows===$days);?></details>
<?php endforeach ?>
<?php foreach (['devices'=>$t('Устройства','Пристрої','Devices'),'countries'=>$t('Страны','Країни','Countries')] as $key=>$label):
if (empty($search[$key])) continue;
$rows=$search[$key];
uasort($rows,static fn($a,$b)=>$b['impressions']<=>$a['impressions']); ?>
<details><summary><?=$label?> · <?=count($rows)?></summary><?php $table($label,$rows);?></details>
<?php endforeach ?>
<?php if(!empty($search['appearance'])):
    $label=$t('Вид в поиске','Вигляд у пошуку','Search appearance');
    $rows=$search['appearance'];
    uasort($rows,static fn($a,$b)=>$b['impressions']<=>$a['impressions']);?>
<details id="ge-appearance"><summary><?=$label?> · <?=count($rows)?></summary>
<p><?=$t('Один показ может относиться к нескольким типам. Строки нельзя суммировать.','Один показ може належати до кількох типів. Рядки не можна підсумовувати.','One impression may belong to multiple formats. Do not add these rows together.')?></p>
<?php $table($label,$rows); ?></details>
<?php endif ?></section>
<section id="ge-queries"><h2><?=$t('Запросы для проверки','Запити для перевірки','Queries to review')?></h2>
<?php $unique=array_unique(array_column(array_merge($search['ctr_opportunities'],$search['ranking_opportunities']),'query'));?>
<p><?=count($unique)?> / <?=count($search['queries'])?> · <?=$t('Группы могут пересекаться. Доступна только выборка запросов.','Групи можуть перетинатися. Доступна лише вибірка запитів.','Groups can overlap. Only disclosed queries are included.')?></p>
<?php foreach ([
'ctr_opportunities'=>$t('CTR ниже 3% · позиция до 10 · от 100 показов','CTR нижче 3% · позиція до 10 · від 100 показів','CTR below 3% · top 10 · at least 100 impressions'),
'ranking_opportunities'=>$t('Позиции 4–20 · от 50 показов','Позиції 4–20 · від 50 показів','Positions 4–20 · at least 50 impressions')
] as $service=>$label):
$items=$search[$service];
usort($items,static fn($a,$b)=>$b['impressions']<=>$a['impressions']);?>
<details id="<?=$service?>"><summary><?=$label?> · <?=count($items)?></summary>
<?php if ($items) $table($t('Запрос','Запит','Query'),$items);?></details>
<?php endforeach ?></section>
<section id="decline_detection"><h2><?=$t('Снижения кликов от 20%','Зниження кліків від 20%','Click drops of at least 20%')?> · <?=count($search['alerts'])?></h2>
<p><?=$t('Сравните те же дни недели. Причина снижения по одному отчёту неизвестна.','Порівняйте ті самі дні тижня. Причина зниження за одним звітом невідома.','Compare the same weekdays. One report cannot establish a cause.')?></p>
<?php $alerts=$search['alerts'];usort($alerts,static fn($a,$b)=>$a['change_percent']<=>$b['change_percent']);
foreach ($limitSearch?array_slice($alerts,0,20):$alerts as $row): ?>
<div class="item"><span><?=$date($row['previous_date'])?> → <?=$date($row['date'])?></span><span><?=$n($row['previous'])?> → <?=$n($row['current'])?></span><b><?=$n($row['change_percent'],2)?>%</b></div>
<?php endforeach ?></section>
<?php endif ?>
<?php if ($landing): ?>
<section id="conversion_opportunities"><h2>GA4 · <?=$t('Целевые страницы','Цільові сторінки','Landing pages')?></h2>
<p><?=$period($landing)?> · <?=$t('Весь файл','Увесь файл','Entire file')?></p><div class="cards">
<?php
$pathText=static function(string $path) use ($t,$e):string {
    // GA4 labels are untrusted text. Do not render query values, credentials or protocol-relative links.
    if (str_starts_with($path,'//') || strpbrk($path,'?#@'.chr(92))!==false || preg_match('/[\x00-\x1F\x7F]/',$path))
        return $t('Путь скрыт','Шлях приховано','Path hidden');
    return $e($path);
};
$sessionsLabel=$t('Сеансы','Сеанси','Sessions');
$eventsLabel=$t('Ключевые события','Ключові події','Key events');
$convertedLabel=$t('Сеансы с ключевым событием','Сеанси з ключовою подією','Sessions with a key event');
$card($sessionsLabel,$n($landing['sessions']));
$card($eventsLabel,$n($landing['events']));
$card($t('Сеансы без адреса','Сеанси без адреси','Unassigned sessions'),$n($landing['unknown']));
$card($convertedLabel,$landing['converted']===null?'—':$n($landing['converted']));
?></div>
<?php if ($landing['converted']===null):
    $issues=$landing['inconsistent']??null; ?>
<p role="alert"><?=$t('Нельзя надёжно определить число сеансов с ключевым событием для всего файла.','Неможливо надійно визначити кількість сеансів із ключовою подією для всього файлу.','The number of sessions with a key event is unavailable for the full file.')?>
<?php if ($issues): ?>
<?php if ($issues['excess']): ?> <?=$t('В отдельных строках расчётное число сеансов с ключевым событием превышает число самих событий.','В окремих рядках розрахована кількість сеансів із ключовою подією перевищує кількість самих подій.','Some rates imply more sessions with a key event than key events.')?><?php endif ?>
<?php if ($issues['fractional']): ?> <?=$t('Некоторые доли не дают целого числа сеансов.','Деякі частки не дають цілого числа сеансів.','Some rates do not yield a whole number of sessions.')?><?php endif ?>
<?php if ($issues['no_sessions']): ?> <?=$t('В отдельных строках указаны события или ненулевая доля при отсутствии сеансов.','В окремих рядках є події або ненульова частка за відсутності сеансів.','Some rows report events or a positive rate with no sessions.')?><?php endif ?>
<br><?=$t('Расхождения в строках с адресом','Розбіжності в рядках з адресою','Inconsistent rows with a page path')?> · <?=$n($issues['assigned'])?>.
<?=$t('Без адреса','Без адреси','Without a path')?> (not set) · <?=$n($issues['unassigned'])?>.
<br><?=$t('Проверьте строки данных, считая от первой строки после заголовка','Перевірте рядки даних, рахуючи з першого рядка після заголовка','Check these data rows, counting from the first row after the header')?> · <?=implode(', ',array_map('intval',$issues['examples']))?><?=$issues['assigned']+$issues['unassigned']>count($issues['examples'])?'…':''?>
<?php endif ?></p>
<?php endif ?>
<?php if ($search && !$samePeriod($landing,$search)): ?>
<p role="alert"><?=$t('Для сохранения выберите одинаковые даты в GA4 и Search Console.','Для збереження виберіть однакові дати в GA4 і Search Console.','Select matching dates in GA4 and Search Console to save.')?></p>
<?php endif ?>
<?php if (isset($landing['assigned'])):
    $assigned=$landing['assigned'];
    $rateLabel=$t('Доля таких сеансов','Частка таких сеансів','Session key event rate');
    $rateText=static fn(?float $rate)=>match(true){
        $rate===null=>'—',
        $rate>0 && $rate<0.0001=>'<'.$n(0.01,2).'%',
        $rate>0.9999 && $rate<1=>'>'.$n(99.99,2).'%',
        default=>$n(100*$rate,2).'%',
    };
    $metrics=[$sessionsLabel=>$n($assigned['sessions']),$eventsLabel=>$n($assigned['events']),
        $convertedLabel=>$n($assigned['converted']),$rateLabel=>$rateText($assigned['rate'])]; ?>
<h3 id="ga4-assigned-title"><?=$t('Страницы с известным адресом','Сторінки з відомою адресою','Identified landing pages')?> · <?=$n($assigned['rows'])?></h3>
<p><?=$t('Здесь учтены только строки с адресом и согласованными показателями. Доля рассчитана по сеансам этих страниц.','Тут враховано лише рядки з адресою та узгодженими показниками. Частку обчислено за сеансами цих сторінок.','Only rows with a page path and consistent metrics are included. The rate uses sessions from these pages only.')?></p>
<dl id="ga4-assigned" class="cards" aria-labelledby="ga4-assigned-title">
<?php foreach ($metrics as $label=>$value): ?>
<div><dt><span class="d-block"><?=$e($label)?></span></dt><dd class="m-0 text-lg"><b><?=$e($value)?></b></dd></div>
<?php endforeach ?></dl>
<?php if (isset($landing['factors']['H25'],$landing['factors']['O11']) && $landing['leaders']):
    $coverage=$landing['factors']['O11']['evidence']; ?>
<p id="ga4-session-rate"><b>H25 · <?=$rateLabel?></b> · <?=$n($coverage['converted_sessions'])?> / <?=$n($coverage['sessions'])?>.
<?=$t('Число сеансов с событием восстановлено по доле из GA4 для каждой страницы. Это не количество заказов.',
'Кількість сеансів із подією відновлено за часткою з GA4 для кожної сторінки. Це не кількість замовлень.',
'The number of sessions with a key event is derived from each page’s GA4 rate. It does not count orders.')?></p>
<details id="ga4-landing-breakdown">
<summary>O11 · <?=$t('Страницы по числу сеансов','Сторінки за кількістю сеансів','Landing pages by sessions')?> · <?=count($landing['leaders'])?> / <?=$n($coverage['groups'])?></summary>
<p><?=$t('Показано до 25 групп с сеансами из отчёта GA4. Путь не подтверждает точный URL. Пропущено строк',
'Показано до 25 груп із сеансами зі звіту GA4. Шлях не підтверджує точну URL-адресу. Пропущено рядків',
'Up to 25 groups with sessions from the GA4 report. A path does not establish an exact URL. Rows skipped')?> · <?=$n($coverage['excluded_rows'])?>.</p>
<div class="scroll" tabindex="0" role="region" aria-label="<?=$t('Целевые страницы','Цільові сторінки','Landing pages')?>">
<table><thead><tr><th scope="col"><?=$t('Путь','Шлях','Path')?></th>
<?php foreach ([$sessionsLabel,$eventsLabel,$convertedLabel,$rateLabel] as $l): ?><th scope="col"><?=$e($l)?></th><?php endforeach ?>
</tr></thead><tbody>
<?php foreach ($landing['leaders'] as $path=>$r): ?>
<tr><td><?=$pathText($path)?></td><td><?=$n($r['sessions'])?></td><td><?=$n($r['events'])?></td>
<td><?=$n($r['converted'])?></td><td><?=$e($rateText($r['converted']/$r['sessions']))?></td></tr>
<?php endforeach ?></tbody></table></div>
</details>
<?php endif ?>
<?php elseif (array_key_exists('assigned',$landing)): ?>
<p><?=$t('Нет строк с адресом и согласованными показателями.','Немає рядків з адресою та узгодженими показниками.','No rows contain both a page path and consistent metrics.')?></p>
<?php endif ?>
<?php if (!array_key_exists('assigned',$landing) || isset($landing['assigned'])): ?>
<h3><?=$t('От 100 сеансов без ключевых событий','Від 100 сеансів без ключових подій','At least 100 sessions with no key events')?> · <?=count($landing['zero'])?></h3>
<p><?=$t('Проверьте настройку событий и назначение страницы. Сеансы включают все каналы.','Перевірте налаштування подій і призначення сторінки. Сеанси охоплюють усі канали.','Check event settings and the purpose of each page. Sessions cover all channels.')?></p>
<?php if(!$offline&&count($landing['zero'])>20): ?>
<p><?=$t('Показаны первые 20 строк по числу сеансов.','Показано перші 20 рядків за кількістю сеансів.','Showing the first 20 rows by sessions.')?></p>
<?php endif ?>
<?php foreach ($offline?$landing['zero']:array_slice($landing['zero'],0,20,true) as $path=>$visits): ?>
<div class="item"><span><?=$pathText($path)?></span><b><?=$n($visits)?></b></div>
<?php endforeach ?>
<?php endif ?></section>
<?php endif ?>
<?php if ($ga): ?>
<section id="ge-titles"><h2>Google Analytics 4</h2><p><?=$period($ga)?></p><div class="cards">
<?php
$card($t('Просмотры','Перегляди','Views'),$n($ga['views']));
$card($t('События','Події','Events'),$n($ga['events']));
$card($t('Ключевые события','Ключові події','Key events'),$n($ga['keys'],floor($ga['keys'])==$ga['keys']?0:2));
$card($t('Заголовки','Заголовки','Titles'),$n(count($ga['titles'])));
?>
</div><p><?=$t('Просмотры сгруппированы по заголовкам. Один заголовок может объединять несколько URL.','Перегляди згруповано за заголовками. Один заголовок може об’єднувати кілька URL.','Views are grouped by title. One title can represent multiple URLs.')?></p>
<?php foreach (array_slice($ga['titles'],0,10,true) as $label=>$views): ?>
<div class="item"><span><?=$e($label)?></span><b><?=$n($views)?></b></div>
<?php endforeach ?></section>
<?php endif ?></main></body></html>
<?php
    }
}
