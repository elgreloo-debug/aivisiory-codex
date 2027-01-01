<?php
declare(strict_types=1);
namespace AIVisiory\Google;
require_once __DIR__.'/StandardExport.php';

final class ExportReport
{
    public static function upload(string $host,string $lang,\PDO $db,int $tenant,int $user,int $project): void
    {
        $reports=[];
        $missingDates=false;
        foreach (['gsc','ga4'] as $source) {
            $file=$_FILES[$source]??null;
            if (!$file || $file['error']===UPLOAD_ERR_NO_FILE) continue;
            try {
                if ($file['error']!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) ||
                    $file['size']>2097152) throw new \InvalidArgumentException();
                $reports[$source]=$source==='gsc'?StandardExport::search($file['tmp_name'],$host):
                    StandardExport::ga4(file_get_contents($file['tmp_name']),$host);
            } catch (\InvalidArgumentException $error) {
                $reports[$source]=false;
                if ($source==='gsc' && $error->getMessage()===StandardExport::MISSING_DATES) $missingDates=true;
            }
        }
        $saved=[];
        $status=null;
        $saveSearch=isset($_POST['save_search']);
        $saveGa=isset($_POST['save_ga4']);
        if ($saveSearch || $saveGa) {
            if (($saveSearch && ($_POST['save_search']!=='1' || empty($reports['gsc']))) ||
                ($saveGa && ($_POST['save_ga4']!=='1' || empty($reports['ga4']))) ||
                !is_string($_POST['export_key']??null)) {
                $status='invalid';
            } else {
                require_once __DIR__.'/SearchExportHistory.php';
                try {
                    $saved=SearchExportHistory::save($db,$tenant,$user,$project,$host,$lang,
                        $saveSearch?$reports['gsc']:null,$_POST['export_key'],$saveGa?$reports['ga4']:null);
                } catch (\InvalidArgumentException|\DomainException $e) {
                    $status='failed';
                } catch (\RuntimeException $e) {
                    if ($e->getMessage()!=='LOCAL_ANALYSIS_RATE_LIMIT') throw $e;
                    $status='limited';
                }
            }
        }
        if ($status==='limited') http_response_code(429);
        elseif ($status || !array_filter($reports)) http_response_code(422);
        self::render($reports,$host,$lang,false,$project,$saved,$status,$missingDates);
    }

    public static function render(array $reports,string $host,string $lang,bool $offline=false,
        int $project=0,array $saved=[],?string $status=null,bool $missingDates=false): void
    {
        $t=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
        $e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $n=static fn($v,$digits=0)=>number_format($v,$digits,$lang==='en'?'.':','," ");
        $title=$t('Статистика проекта','Статистика проєкту','Project statistics');
        $css=__DIR__.'/../../public/assets/css/google-export.css';
        $search=$reports['gsc']??null;
        $ga=$reports['ga4']??null;
        $period=static fn($r)=>$e($r['start']).' — '.$e($r['end']);
        $card=static function($name,$value) use ($e) {
            echo '<div><span>'.$e($name).'</span><strong>'.$e($value).'</strong></div>';
        };
        $clickLabel=$t('Клики','Кліки','Clicks');
        $impressionLabel=$t('Показы','Покази','Impressions');
        $positionLabel=$t('Позиция','Позиція','Position');
        $table=static function($label,$rows) use ($e,$n,$clickLabel,$impressionLabel,$positionLabel) {
            echo '<div class="scroll" tabindex="0"><table><thead><tr>';
            foreach ([$label,$impressionLabel,$clickLabel,'CTR',$positionLabel] as $head) echo '<th>'.$e($head).'</th>';
            echo '</tr></thead><tbody>';
            foreach ($rows as $key=>$r) {
                echo '<tr><td>'.$e($r['query']??$key).'</td><td>'.$n($r['impressions']).'</td><td>'.$n($r['clicks']).'</td><td>'.
                    ($r['impressions']?$n(100*$r['clicks']/$r['impressions'],2).'%':'—').'</td><td>'.
                    ($r['position']===null?'—':$n($r['position'],2)).'</td></tr>';
            }
            echo '</tbody></table></div>';
        };
?>
<!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?> · <?=$e($host)?></title>
<?php if ($offline): ?><style><?=file_get_contents($css)?></style>
<?php else: ?><link rel="stylesheet" href="/aivisiory/assets/css/google-export.css?v=<?=substr(hash_file('sha256',$css),0,12)?>"><?php endif ?>
</head><body><main><header><b>AIVisiory.com</b> / <?=$title?></header><h1><?=$e($host)?></h1>
<?php if ($saved): ?>
<section id="search-history">
<h2><?=$t('Проверки в истории проекта','Перевірки в історії проєкту','Checks in project history')?></h2>
<p><?=$t('Откройте результат для просмотра, PDF или CSV. Исходные файлы не сохранены.','Відкрийте результат для перегляду, PDF або CSV. Вихідні файли не збережено.','Open a result to view it or export PDF or CSV. Source files were not saved.')?></p>
<?php foreach ($saved as $item):
$name=\AIVisiory\ServiceWorkbench\Catalog::title($item['service'],$lang);
$href=\AIVisiory\ServiceWorkbench\Text::link($project,$lang,$item['id']).'#service-content'; ?>
<a class="item" data-check="<?=$e($item['service'])?>" href="<?=$e($href)?>"><span><?=$e($name)?></span><b>#<?=(int)$item['id']?> →</b></a>
<?php endforeach ?>
<a class="item" href="/aivisiory/analysis-workspace?project_id=<?=$project?>&amp;lang=<?=$e($lang)?>#standard-google-export"><?=$t('Начать новую проверку','Почати нову перевірку','Start a new check')?> →</a>
</section>
<?php else: ?>
<p><?=$t('Данные из файлов. Отчёт не сохраняется в истории.','Дані з файлів. Звіт не зберігається в історії.','File data. This report is not saved in history.')?></p>
<?php if ($status): ?>
<p role="alert"><?=match($status){
    'invalid'=>$t('Проверьте файлы для выбранных источников.','Перевірте файли для вибраних джерел.','Check the files for the selected sources.'),
    'limited'=>$t('Достигнут лимит запусков. Повторите через 10 минут.','Досягнуто ліміту запусків. Повторіть через 10 хвилин.','Run limit reached. Retry in 10 minutes.'),
    default=>$t('Проверки не сохранены. Проверьте файл и повторите.','Перевірки не збережено. Перевірте файл і повторіть.','Checks were not saved. Check the file and retry.')
}?></p>
<?php endif; endif ?>
<?php if (!$reports): ?><p role="alert"><?=$t('Выберите файл до 2 МБ.','Виберіть файл до 2 МБ.','Choose a file up to 2 MB.')?></p><?php endif ?>
<?php foreach ($reports as $source=>$result) if (!$result): ?>
<?php if ($source==='gsc' && $missingDates): ?>
<p role="alert">Search Console · <?=$t('В таблице пропущены даты. Загрузите отчёт со всеми днями периода, включая дни без показов.','У таблиці пропущено дати. Завантажте звіт за всі дні періоду, включно з днями без показів.','Dates are missing. Upload a report covering every day in the period, including days without impressions.')?></p>
<?php else: ?>
<p role="alert"><?=$source==='gsc'?'Search Console':'GA4'?> · <?=$t('Проверьте домен, столбцы и размер файла до 2 МБ.','Перевірте домен, стовпці та розмір файлу до 2 МБ.','Check the domain, columns and 2 MB file limit.')?></p>
<?php endif ?>
<?php endif ?>
<?php if ($search && $ga && $period($ga)!==$period($search)): ?>
<p role="alert"><?=$t('У источников разные периоды.','Джерела мають різні періоди.','The sources cover different periods.')?></p>
<?php endif ?>
<?php if ($search): ?>
<section><h2>Search Console</h2><p><?=$period($search)?></p><div class="cards">
<?php
$card($clickLabel,$n($search['clicks']));
$card($impressionLabel,$n($search['impressions']));
$card('CTR',$n(100*$search['clicks']/$search['impressions'],2).'%');
$card('≈ '.$positionLabel,$n($search['position'],2));
?>
</div><p><?=$t('Итоги по датам. Средняя позиция взвешена по показам. Страницы и запросы показаны отдельно.','Підсумки за датами. Середня позиція зважена за показами. Сторінки та запити показано окремо.','Totals by date. Position is weighted by impressions. Pages and queries are separate reports.')?></p>
<?php if(isset($search['windows'])): ?>
<h3><?=$t('Первые и последние 7 дней','Перші й останні 7 днів','First and last 7 days')?></h3>
<p><?=$period($search['windows'][0])?> → <?=$period($search['windows'][1])?></p>
<?php foreach (['clicks'=>$clickLabel,'impressions'=>$impressionLabel] as $key=>$label):
$trend=$search['growth'][$key];?>
<div class="item"><span><?=$label?></span><span><?=$n($trend['first'])?> → <?=$n($trend['last'])?></span><b><?=$trend['percent_change']===null?'—':$n($trend['percent_change'],2).'%'?></b></div>
<?php endforeach;endif ?>
<?php
$days=$search['days'];
krsort($days);
$pages=$search['pages'];
uasort($pages,static fn($a,$b)=>$b['impressions']<=>$a['impressions']);
foreach ([$t('По дням','За днями','Daily totals')=>$days,$t('Страницы','Сторінки','Pages')=>$pages] as $label=>$rows): ?>
<details><summary><?=$label?> · <?=count($rows)?></summary><?php $table($rows===$days?$t('Дата','Дата','Date'):'URL',$rows);?></details>
<?php endforeach ?></section>
<section><h2><?=$t('Запросы для проверки','Запити для перевірки','Queries to review')?></h2>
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
foreach ($alerts as $row): ?>
<div class="item"><span><?=$e($row['previous_date'])?> → <?=$e($row['date'])?></span><span><?=$n($row['previous'])?> → <?=$n($row['current'])?></span><b><?=$n($row['change_percent'],2)?>%</b></div>
<?php endforeach ?></section>
<?php endif ?>
<?php if ($ga): ?>
<section><h2>Google Analytics 4</h2><p><?=$period($ga)?></p><div class="cards">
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
