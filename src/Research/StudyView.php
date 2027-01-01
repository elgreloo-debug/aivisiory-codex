<?php
declare(strict_types=1);
use AIVisiory\Research\{Study,StudySources,StudyFocus};
use AIVisiory\Security\Security;

require_once __DIR__.'/ReportOverview.php';
require_once __DIR__.'/GrowthBrief.php';
require_once __DIR__.'/PageProfit.php';
$type=$integer('study');
$disavowFragment=isset($_GET['disavow_fragment']);
if($disavowFragment&&($type!==13||$historyPost||$_GET['disavow_fragment']!=='1'
    ||!isset($_GET['version'])||isset($_GET['signal'])||isset($_GET['grid_fragment'])))
    throw new InvalidArgumentException('INVALID_REQUEST');
if(isset(\AIVisiory\Research\DecisionLab::NAMES[$type])){require __DIR__.'/DecisionView.php';return;}
if(isset($_GET["signal"])){require __DIR__."/SignalForm.php";exit;}
$version=isset($_GET['version'])?$integer('version'):0;
$liveStudy=$version>0&&$type>=10&&$type<=21;
if(isset($_GET['grid_fragment'])&&(!$liveStudy||$historyPost||$_GET['grid_fragment']!=='1'))
    throw new InvalidArgumentException('INVALID_REQUEST');
$before=isset($_GET['before'])?$integer('before'):0;
$study=new Study($active['hostname']);
$sample=$study->examples($type);
$back='/aivisiory/analysis-workspace?project_id='.$project.'&lang='.$lang;
$url=$back.'&study='.$type;
$fromTool=isset($_GET['from_tool'])?$integer('from_tool'):0;
if($fromTool){
    require_once __DIR__.'/SiteMetrics.php';
    if(\AIVisiory\Research\SiteMetrics::source($fromTool)!==$type)throw new InvalidArgumentException();
    $url.='&from_tool='.$fromTool;
}
$error=false;
$planId=$type===16 && $version && isset($_GET['forecast_version'])?$integer('forecast_version'):0;
$gridBase=['project_id'=>$project,'lang'=>$lang,'study'=>$type]+($version?['version'=>$version]:[]);
if($planId)$gridBase['forecast_version']=$planId;
if($before)$gridBase['before']=$before;
if($fromTool)$gridBase['from_tool']=$fromTool;
$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$tr=static fn($s)=>explode('|',$s)[['ru'=>0,'uk'=>1,'en'=>2][$lang]];
$versionsFragment=isset($_GET['versions_fragment']);
if($versionsFragment&&($_SERVER['REQUEST_METHOD']!=='GET'||$_GET['versions_fragment']!=='1'||isset($_GET['grid_fragment'])||isset($_GET['disavow_fragment'])))
    throw new InvalidArgumentException('INVALID_REQUEST');
$compareForecast=null;
if($type===16&&$version){
    $compareForecast=static function(array $v)use($version,$tr,$url,$e):string{
        $prior=(int)$v['id'];
        if($version<=$prior)return '—';
        return '<a href="'.$e($url.'&version='.$version.'&forecast_version='.$prior.'#traffic-check').'">'.
            $tr('Сверить с прогнозом|Звірити з прогнозом|Compare with forecast').' #'.$prior.'</a>';
    };
}
if($versionsFragment){
    if($planId && $planId>=$version)throw new InvalidArgumentException('INVALID_REQUEST');
    session_write_close();
    echo $store->versionTable($type,$before,$_GET,$lang,$gridBase,$compareForecast);
    return;
}
$session=$store->studyPage($type,$version,$before,$planId,false);
if($type===13&&$version){
    require_once __DIR__.'/DisavowTable.php';
    $disavowBase=['project_id'=>$project,'lang'=>$lang,'study'=>13,'version'=>$version];
    if($fromTool)$disavowBase['from_tool']=$fromTool;
    if($disavowFragment){
        session_write_close();
        echo \AIVisiory\Research\DisavowTable::render($db,$_GET,$lang,$disavowBase,$session['selected']['rows'],$active['hostname']);
        return;
    }
}
if($historyPost){
    Security::requireCsrf($_POST['csrf']??null);
    try{
        if(isset($_POST['disavow'])||isset($_POST['disavow_json'])||isset($_POST['disavow_review'])){
            if($type!==13||!$version)throw new InvalidArgumentException();
            $txt=\AIVisiory\Research\DisavowTable::download($_POST,$session['selected']['rows'],$active['hostname']);
            header('Content-Type: text/plain; charset=utf-8');
            header('Content-Disposition: attachment; filename="disavow-review.txt"');
            echo $txt;exit;
        }
        if(isset($_POST['frequency'])){
            if(!in_array($_POST['frequency'],['0','1','7'],true))throw new InvalidArgumentException();
            $store->subscribe($type,(int)$_POST['frequency']);
            $dest=$url.($version?'&version='.$version:'').'#schedule';
        }else{
            $file=$_FILES['data']??null;
            $source=$_POST['rows']??'';
            if($file&&$file['error']!==UPLOAD_ERR_NO_FILE){
                if($file['error']!==UPLOAD_ERR_OK||$file['size']>1048576||!is_uploaded_file($file['tmp_name']))throw new InvalidArgumentException();
                $source=file_get_contents($file['tmp_name']);
            }
            if($type===21&&($_POST['owner']??'')!=='yes')throw new InvalidArgumentException();
            $rows=StudySources::parse($type,$source,$active['hostname']);
            $saved=$store->saveStudy($type,$_POST['label']??'',$rows,isset($_POST['append'])?$version:0);
            $dest=$url.'&version='.$saved.'#results';
            if($type===10&&($_POST['chunk']??'')==='1'){
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['version'=>$saved],JSON_THROW_ON_ERROR);
                exit;
            }
        }
        header('Location: '.$dest,true,303);exit;
    }catch(InvalidArgumentException|JsonException|TypeError){$error=true;http_response_code(422);}
}
$csrf='<input type="hidden" name="csrf" value="'.$e(Security::csrfToken()).'">';
$selected=$session['selected'];
$rows=$selected['rows']??$sample;
try{
    $results=$study->run($type,$rows)['result'];
    if($planId){
        require_once __DIR__.'/TrafficBacktest.php';
        $planned=$study->run(16,$session['plan']['rows'])['result'];
        $accuracy=\AIVisiory\Research\TrafficBacktest::compare($planned,$results);
    }
}catch(InvalidArgumentException|TypeError){
    if(!$selected)throw new InvalidArgumentException('INVALID_SAMPLE');
    $results=[];
    $error=true;
}
$title=$tr(Study::TYPES[$type]);
$labels=require __DIR__.'/StudyLabels.php';
require_once __DIR__.'/../Ui/Grid.php';
$tools='';
require_once __DIR__.'/StudyFocus.php';
[$priority,$focusTip]=StudyFocus::select($type,$results);
$focus=($_GET['focus']??'')==='review'&&$priority;
$shown=$focus?$priority:$results;
if(!$results&&isset($_GET['grid_fragment']))throw new InvalidArgumentException('INVALID_REQUEST');
if($results){
    $titles=array_map(static fn($k)=>isset($labels[$k])?$tr($labels[$k]):$k,array_keys($results[0]));
    $gridScope=$gridBase+($focus?['focus'=>'review']:[]);
    if($liveStudy){
        require_once __DIR__.'/StudyResultTable.php';
        [$studyGrid,$studyTable]=\AIVisiory\Research\StudyResultTable::render(
            $db,$_GET,$lang,$gridScope,$title,$titles,$shown);
        if($studyGrid->fragment){echo $studyTable;return;}
        $gridBase+=['grid_q'=>$studyGrid->search,'grid_sort'=>$studyGrid->sort,'grid_dir'=>strtolower($studyGrid->direction)];
    }else{
        [$shown,$tools]=\AIVisiory\Ui\Grid::computed($db,$_GET,$lang,$titles,$shown,$gridScope);
        $shown=array_values($shown);
    }
}
$versionTable=$store->versionTable($type,$before,$_GET,$lang,$gridBase,$compareForecast);
require_once __DIR__.'/../Ui/ProjectBar.php';
$pick=\AIVisiory\Ui\ProjectBar::options($db,$id['tenant_id'],$id['user_id'],$project);
$bar=\AIVisiory\Ui\ProjectBar::render($pick,$project,$lang,'study',$type);
$name=$selected['label']??'DEMO';
$purpose=match($type){
10=>'Сопоставьте запросы со страницами и найдите темы, которые стоит раскрыть подробнее.|Зіставте запити зі сторінками й знайдіть теми, які варто розкрити докладніше.|Match queries to pages and find topics worth covering in more detail.',
11=>'Сравните ответы ИИ с фактами о компании и найдите сведения, которые нужно уточнить на сайте.|Порівняйте відповіді ШІ з фактами про компанію та знайдіть відомості, які варто уточнити на сайті.|Compare AI answers with company facts to see what needs clarification on your site.',
12=>'Разделите визиты роботов и переходы из ИИ, чтобы оценить источники трафика.|Відокремте візити роботів від переходів із ШІ, щоб оцінити джерела трафіку.|Separate bot visits from AI referrals to understand traffic sources.',
13=>'Сравните качество ссылок и выберите площадки для размещения.|Порівняйте якість посилань і виберіть майданчики для розміщення.|Compare link quality to prioritize outreach opportunities.',
14=>'Сравните позиции с конкурентами и найдите запросы, по которым сайт уступает.|Порівняйте позиції з конкурентами й знайдіть запити, за якими сайт відстає.|Compare rankings to find queries where competitors lead.',
15=>'Сравните вклад каналов в выручку, чтобы распределить бюджет.|Порівняйте внесок каналів у виторг, щоб розподілити бюджет.|Compare channel contributions to revenue to allocate your budget.',
16=>'Оцените, как трафик и расходы влияют на ожидаемую прибыль.|Оцініть вплив трафіку й витрат на очікуваний прибуток.|Estimate how traffic and costs affect projected profit.',
17=>'Сравните изменения в двух группах страниц, чтобы оценить результат эксперимента.|Порівняйте зміни у двох групах сторінок, щоб оцінити результат експерименту.|Compare changes across two groups of pages to evaluate an experiment.',
18=>'Найдите ошибки в контактах филиалов, чтобы клиенты могли связаться с вами.|Знайдіть помилки в контактах філій, щоб клієнти могли зв’язатися з вами.|Find incorrect branch details so customers can reach you.',
19=>'Проверьте отзывы клиентов и подготовьте ответы на них.|Перегляньте відгуки клієнтів і підготуйте відповіді.|Review customer feedback and prepare replies.',
20=>'Сравните видимость на картах и узнайте, где конкуренты заметнее.|Порівняйте видимість на мапах і дізнайтеся, де конкуренти помітніші.|Compare map visibility to see where competitors stand out.',
21=>'Проверьте данные филиала и определите, что обновить в профиле компании.|Перевірте дані філії та визначте, що оновити в профілі компанії.|Review branch data to decide what to update in your business profile.',
};
$hint=match($type){
10=>'GSC · query + url + clicks. Для zero и searches нужен отдельный источник измерений.|GSC · query + url + clicks. Для zero та searches потрібне окреме джерело.|GSC · query + url + clicks. Use measured search behavior for zero and searches.',
11=>'Сравнение текстов. Проверьте расхождения вручную и добавьте подтверждение на целевой странице.|Порівняння текстів. Перевірте розбіжності вручну та додайте доказ на сторінці.|Exact comparison. Review discrepancies and publish evidence on the page.',
12=>'Проверка источника по импортированным отметкам. User-Agent сам по себе не подтверждает робота.|Перевірка за імпортованими ознаками. User-Agent не підтверджує робота.|Verification flags come from the import. User-Agent alone is insufficient.',
13=>'Баллы за доступную ссылку 40, тему 30, rel 20, анкор 10. Общий IP может быть CDN. В hrefs нужны все URL через пробел.|Бали за доступне посилання 40, тему 30, rel 20, анкор 10. Спільна IP може бути CDN. У hrefs усі URL через пробіл.|Live link 40, topic 30, rel 20, anchor 10. Shared IP may be a CDN. Supply all URLs separated by spaces in hrefs.',
14=>'Видимость 100 / место. Для прогноза нужны 7 дней подряд. Диапазон по максимальной ошибке за период до 30 дней. Совпадение дат не доказывает связь.|Видимість 100 / місце. Потрібні 7 днів. Межі за найбільшою похибкою до 30 днів. Збіг дат не доводить зв’язок.|Visibility is 100 / rank. Forecast after 7 days with maximum error over up to 30 days. Coincidence is not causation.',
15=>'Один заказ учитывается один раз. Оценка GSC по долям кликов. Сравнивайте модели отдельно.|Замовлення враховано раз. Оцінка GSC за частками кліків. Порівнюйте моделі окремо.|One count per order. GSC estimates use click shares. Compare models separately.',
16=>'Прибыль = визиты × конверсия × чек × маржа − расходы. Сигнал при отклонении от сезонной базы на 20%.|Прибуток = візити × конверсія × чек × маржа − витрати. Поріг 20%.|Profit = visits × conversion × order value × margin − costs. Seasonal alert threshold 20%.',
17=>'Разница средних изменений на URL. Сопоставьте периоды и группы. Причинность не подтверждена.|Різниця середніх змін на URL. Зіставте періоди та групи. Причинність не доведена.|Difference in mean changes per URL. Match groups and periods. Not causal evidence.',
18=>'Сверьте названия, адреса и телефоны с эталоном филиала. Данные из файла.|Зіставте назви, адреси та телефони з еталоном філії. Дані з файлу.|Compare directory entries with branch details from your file.',
19=>'Черновики для проверки. Публикация отключена.|Чернетки для перевірки. Публікацію вимкнено.|Review drafts. Publishing disabled.',
21=>'Найдите филиал по названию, ID или адресу в файле владельца. Нет подключения к Google Business Profile. Запись изменений отключена.|Знайдіть філію за назвою, ID або адресою у файлі власника. Google Business Profile не підключено. Зміни вимкнено.|Find a branch by name, ID or address in the owner’s file. Google Business Profile is offline. No publishing.',
20=>'Сравнение только в одной точке с одинаковым радиусом и запросом.|Лише однакові координати, радіус і запит.|Match exact coordinates, radius and query.'
};
?>
<!doctype html><html lang="<?=$lang?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$e($title)?> · AIVisiory</title>
<link rel="stylesheet" href="/aivisiory/assets/css/study.css">
<script src="/aivisiory/assets/js/report-csv.js" defer></script>
<script src="/aivisiory/assets/js/study.js" defer></script><link rel="stylesheet" href="/aivisiory/assets/css/cabinet.css"><script src="/aivisiory/assets/js/cabinet.js" defer></script><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script><link rel="stylesheet" href="/aivisiory/assets/css/grid.css"></head>
<body class="study-client"><?php require_once __DIR__.'/../Navigation/ClientRail.php';
echo \AIVisiory\Navigation\ClientRail::html('study',$lang,$project,$active['hostname']);?><header><a href="<?=$e($back)?>">← <?=$e($active['hostname'])?></a> · AIVisiory</header>
<main><?=$bar?>
<form method="get"><input type="hidden" name="project_id" value="<?=$project?>"><input type="hidden" name="lang" value="<?=$lang?>">
<label><?=$tr('Раздел|Розділ|Section')?> <select name="study">
<?php foreach(Study::TYPES+\AIVisiory\Research\DecisionLab::NAMES as $k=>$text):?><option value="<?=$k?>" <?=$type===$k?'selected':''?>><?=$tr($text)?></option><?php endforeach?>
</select></label> <button><?=$tr('Открыть|Відкрити|Open')?></button></form>
<h1><?=$title?></h1><p class="page-purpose"><?=$tr($purpose)?></p>
<div class="v-facts">
 <a href="#import"><?=$tr('Источник|Джерело|Source')?><b><?=$e($name)?> ↗</b></a>
 <?php if($results):?>
 <a href="#results"><?=$tr('Результаты|Результати|Results')?><b><?=count($results)?></b></a>
 <a href="#results"><?=$tr('Требуют проверки|Потребують перевірки|Need review')?><b><?=count($priority)?> / <?=count($results)?></b></a>
 <?php endif?>
 <a href="#versions"><?=$tr('История данных|Історія даних|Data history')?><b><?=$tr('Мои версии|Мої версії|My versions')?> →</b></a>
</div>
<?=\AIVisiory\Research\ReportOverview::study($type,$results,$priority,$tr,$focusTip,!$selected)?>
<?=\AIVisiory\Research\GrowthBrief::render($type,$results,$priority,$tr,$focusTip,!$selected,$labels)?>
<?=($type===15)?\AIVisiory\Research\PageProfit::render($results,$tr,!$selected):''?>
<?php if($fromTool):?><a class="study-return" href="<?=$e($back.'&research='.$fromTool.'&view=site')?>"><?=$tr('К анализу проекта|До аналізу проєкту|Return to project analysis')?> →</a><?php endif?>
<?php if($error):?><p role="alert"><?=$tr('Проверьте поля, домен, формат и дубли. Данные не изменены.|Перевірте поля, домен, формат та дублі. Дані без змін.|Check fields, host, format and duplicates. No changes saved.')?></p><?php endif?>
<details id="import" <?=$error||($_GET['open_import']??'')==='1'?'open':''?>><summary><?=$tr('Импорт и редактирование|Імпорт і редагування|Import and edit')?></summary><p><?=$tr($hint)?></p>
<form method="post" enctype="multipart/form-data" id="save">
<?=$csrf?>
<label><?=$tr('Название версии|Назва версії|Version name')?> <input name="label" maxlength="100" value="<?=$e(is_string($_POST['label']??null)?$_POST['label']:$name)?>" required></label>
<p>CSV · TSV · JSON · NDJSON · 1 MiB · <?=$type===10?5000:1000?> <?=$tr('строк|рядків|rows')?></p>
<?php if($type===10):?><p>DataForSEO Labs JSON · keyword_suggestions / related_keywords · location_code · language_code · keyword_info</p><?php endif?>
<?php if($type===12):?><p>GA4 runReport JSON · date · hostName · landingPage · sessionSource · sessionMedium · sessions · keyEvents · totalRevenue · metadata.currencyCode</p><?php endif?>
<label><?=$tr('Загрузить вместо текста|Завантажити замість тексту|File overrides text')?> <input type="file" name="data" accept=".json,.jsonl,.ndjson,.csv,.tsv"></label>
<?php if($type===21):?><label><input name="owner" type="checkbox" value="yes" required> <?=$tr('Есть разрешение владельца на импорт|Є дозвіл власника на імпорт|Owner authorized this import')?></label><?php endif?>
<div id="row-editor" hidden><label><?=$tr('Редактировать строку|Редагувати рядок|Edit row')?> <input id="line" type="number" min="1" value="1"></label>
<button type="button" id="add"><?=$tr('Дублировать строку|Дублювати рядок|Duplicate row')?></button>
<button type="button" id="remove"><?=$tr('Убрать строку|Видалити рядок|Remove row')?></button>
<div id="fields"></div></div>
<?php
// Avoid embedding a second, unpaged copy of a large source inside the closed editor.
$deferRows=$liveStudy&&count($rows)>25&&($_GET['open_import']??'')!=='1'&&!$historyPost;
if($deferRows):?>
<p data-study-source><a href="?<?=$e(http_build_query($gridBase+($focus?['focus'=>'review']:[])+['open_import'=>'1']))?>#import"><?=$tr('Загрузить исходные строки для редактирования|Завантажити вихідні рядки для редагування|Load source rows to edit')?> (<?=count($rows)?>)</a></p>
<?php endif?>
<label><?=$tr('Строки и поля|Рядки та поля|Rows and fields')?> <textarea name="rows" spellcheck="false"><?=$e(is_string($_POST['rows']??null)?$_POST['rows']:($deferRows?'':json_encode($rows,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)))?></textarea></label>
<?php if($version):?><label><input type="checkbox" name="append"> <?=$tr('Продолжить версию|Продовжити версію|Append to version')?> #<?=$version?></label><?php endif?>
<button><?=$tr('Сохранить новую версию|Зберегти нову версію|Save new version')?></button>
<p role="alert" id="upload-error" hidden><?=$tr('Пакет отклонён. Проверьте формат, затем откройте последнюю сохранённую версию для продолжения.|Пакет відхилено. Перевірте формат та відкрийте останню збережену версію.|Batch failed. Check the format and reopen the latest saved version to continue.')?> <a href="<?=$e($url)?>#versions"><?=$tr('Версии|Версії|Versions')?></a></p>
<output id="batch-status" aria-live="polite"></output><progress hidden aria-label="<?=$tr('Сохранение|Збереження|Saving')?>"></progress></form></details>
<details id="versions" <?=$before||isset($_GET['versions_sort'])||isset($_GET['versions_q'])?'open':''?>><summary><?=$tr('Мои версии|Мої версії|My versions')?></summary>
<a href="<?=$e($url)?>">DEMO</a>
<?=$versionTable?>
</details>
<?php if(in_array($type,[11,13,14],true)):?>
<details id="schedule" <?=$session['alerts']?'open':''?>><summary><?=$tr('Уведомления в кабинете|Сповіщення в кабінеті|Inbox')?> · <?=$e($session['due']?:'—')?></summary>
<p><?=$tr('Только новые версии. Без внешних запросов.|Лише нові версії. Без зовнішніх запитів.|New versions only. No external requests.')?></p>
<form method="post"><?=$csrf?><label><?=$tr('Частота|Частота|Frequency')?> <select name="frequency"><option value="1"><?=$tr('Ежедневно|Щодня|Daily')?></option><option value="7"><?=$tr('Еженедельно|Щотижня|Weekly')?></option><option value="0"><?=$tr('Отключить|Вимкнути|Unsubscribe')?></option></select></label> <button><?=$tr('Применить|Застосувати|Apply')?></button></form>
<?php foreach($session['alerts'] as $alert)foreach(json_decode($alert['payload'],true)['metrics'] as $m):?>
<?php if(!empty($m['failed'])):?><p>#<?=$m['version']?> · <?=$tr('Ошибка формата. Нужен новый файл.|Помилка формату. Потрібен новий файл.|Invalid format. Upload a new file.')?></p><?php continue;endif?>
<p><a href="<?=$e($url)?>&amp;version=<?=$m['version']?>">#<?=$m['version']?></a> · <?=$alert['created_at']?> UTC · <?=$tr('Проверить|Перевірити|Review')?> <?=$m['count']?> · <?=$tr('Повторить|Повторити|Retry')?> <?=$m['retry']?></p>
<?php endforeach?></details><?php endif?>
<?php if($results):?><section id="results"><?php if($fromTool&&$version):?><a href="<?=$e($back.'&research='.$fromTool.'&view=site')?>"><?=$tr('Открыть последний расчёт|Відкрити останній розрахунок|Open latest calculation')?> →</a><?php endif?><h2><?=$e($name)?> · <?=count($results)?></h2>
<?php if($type===16)require __DIR__.'/TrafficBacktestView.php';?>
<?php if($type===12&&array_filter(array_column($results,'quality'))):?>
<p role="status"><?=$tr('GA4 · данные ограничены. PARTIAL — часть строк, THRESHOLDED — пороги, SAMPLED — выборка, GROUPED — объединение строк. Не используйте их как полный итог.|GA4 · дані обмежено. PARTIAL — частина рядків, THRESHOLDED — пороги, SAMPLED — вибірка, GROUPED — об’єднання рядків. Не вважайте їх повним підсумком.|GA4 data limitations. PARTIAL — missing rows, THRESHOLDED — privacy thresholds, SAMPLED — sampling, GROUPED — grouped rows. Do not treat these as complete totals.')?></p>
<?php endif?>
<?php if($version):?><p>#<?=$version?> · <?=$tr('Дубли исключены|Дублі вилучено|Duplicates removed')?> <?=$selected['duplicates']?></p><?php endif?>
<?php if($priority):?>
<div class="study-focus">
<strong><?=$selected?'':'DEMO · '?><?=$tr('Проверить в первую очередь|Перевірити насамперед|Check first')?> · <?=count($priority)?> / <?=count($results)?></strong>
<p><?=$tr($focusTip)?></p>
<a href="?<?=$e(http_build_query($gridBase+($focus?[]:['focus'=>'review'])))?>#results"><?=$focus?$tr('Все строки|Усі рядки|All rows'):$tr('Только для проверки|Лише для перевірки|Only flagged rows')?></a>
</div>
<?php endif?>
<?=$tools?><?php if($type===21&&!$liveStudy):?><label><?=$tr('Филиал|Філія|Branch')?> <select id="location"><?php foreach($shown as $i=>$item):?><option value="<?=$i?>"><?=$e($item['branch'].' · '.$item['location'])?></option><?php endforeach?></select></label><?php endif?>
<div class="table-actions">
<details class="study-columns" hidden><summary><?=$tr('Столбцы|Стовпці|Columns')?></summary>
<div><button type="button" id="all-columns"><?=$tr('Показать все|Показати всі|Show all')?></button></div></details><button type="button" id="csv"><?=$tr('Скачать|Завантажити|Download')?> CSV</button>
<?php if($liveStudy):?><small><?=$tr('CSV содержит загруженные строки и видимые столбцы.|CSV містить завантажені рядки й видимі стовпці.|CSV includes loaded rows and visible columns.')?></small>
<?php else:?><label><?=$tr('Поиск на странице|Пошук на сторінці|Search this page')?> <input type="search" id="filter"></label> <output id="count" aria-live="polite"></output><?php endif?></div>
<?php if($liveStudy):?><div id="study-grid" data-saved-study><?=$studyTable?></div>
<?php else:?><div id="study-grid" role="region" tabindex="0" aria-label="<?=$title?>">
<table><caption><?=$title?></caption><thead><tr><?php foreach(array_keys($results[0]) as $k):?><th scope="col" data-key="<?=$e($k)?>"><?=$e(isset($labels[$k])?$tr($labels[$k]):$k)?></th><?php endforeach?></tr></thead>
<tbody><?php foreach($shown as $r):?><tr><?php foreach($r as $v):?><td><?=$v===null?'—':(is_bool($v)?($v?$tr('Да|Так|Yes'):$tr('Нет|Ні|No')):$e($v))?></td><?php endforeach?></tr><?php endforeach?></tbody></table></div><?php endif?>
</section><?php endif?>
<?php if($results&&$version&&$type===13):?>
<details id="disavow-review"<?=isset($_GET['disavow_page'])||isset($_GET['disavow_q'])?' open':''?>><summary>Disavow</summary>
<?=\AIVisiory\Research\DisavowTable::render($db,$_GET,$lang,$disavowBase,$selected['rows'],$active['hostname'])?>
<form id="disavow" method="post"><p role="alert" hidden><?=$tr("Проверьте выбор и доступ|Перевірте вибір і доступ|Check selection and access")?></p><?=$csrf?>
<input type="hidden" name="disavow_review" value="1">
<p data-selection hidden><?=$tr('Выбрано доменов|Вибрано доменів|Selected domains')?> · <output>0</output>
<button type="button" data-clear><?=$tr('Снять все отметки|Зняти всі позначки|Clear selection')?></button></p>
<label><input type="checkbox" name="confirm" value="yes" required> <?=$tr('Я проверил выбор. Только файл.|Я перевірив вибір. Лише файл.|Reviewed. File only.')?></label>
<button><?=$tr('Скачать|Завантажити|Download')?> TXT</button></form>
<script defer src="/aivisiory/assets/js/disavow.js?v=<?=substr(hash_file('sha256',__DIR__.'/../../public/assets/js/disavow.js'),0,12)?>"></script>
</details><?php endif?>
</main></body></html>
