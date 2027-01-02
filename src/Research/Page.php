<?php
declare(strict_types=1);
namespace AIVisiory\Research;
require_once __DIR__.'/ReportOverview.php';
require_once __DIR__."/SerpPanel.php";
require_once __DIR__.'/Reports.php';
require_once __DIR__.'/Insights.php';
require_once __DIR__."/Discovery.php";
require_once __DIR__.'/Menu.php';
require_once __DIR__.'/Requests.php';
require_once __DIR__."/SandboxFeed.php";

final class Page {
    public static function render(int $project,string $host,string $lang,array $params,?array $history=null):void {
        $tableRows=[];$tools=$bar='';
        $catalog=json_decode(file_get_contents(__DIR__.'/../../config/research_services.json'),true,16,JSON_THROW_ON_ERROR);
        $num=static function(string $key,int $default=0)use($params):int{
            $x=$params[$key]??(string)$default;
            if(!is_string($x)||!preg_match('/^(0|[1-9][0-9]{0,2})$/D',$x))throw new \InvalidArgumentException('INVALID_REQUEST');
            return (int)$x;
        };
        $id=$num('research',44);
        if(!isset($catalog[$id]))throw new \InvalidArgumentException('INVALID_REQUEST');
        $private=($params['view']??null)==='history';
        if($private&&(!$history||!in_array($id,[50,73],true)||isset($params['site_fragment'])))
            throw new \InvalidArgumentException('INVALID_REQUEST');
        $liveLink='';
        if(PHP_SAPI!=='cli'){
            require_once __DIR__.'/SiteScreen.php';
            $connection=\AIVisiory\Infrastructure\Db::connect();
            $who=\AIVisiory\Security\Security::requireIdentity($_SESSION);
            if(!$private&&SiteScreen::show($connection,$who,$project,$host,$lang,$id,$catalog,$params))return;
            $liveLink='?'.http_build_query(['project_id'=>$project,'lang'=>$lang,'research'=>$id,'view'=>'site']);
        }
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $base='/aivisiory/analysis-workspace?project_id='.$project.'&lang='.$lang;
        $ordered=[];
        foreach(Menu::groups($lang) as [$group,,$ids])foreach($ids as $key)$ordered[$key]=$catalog[$key][$lang];
        if($private){
            $t=static fn(string $v)=>explode('|',$v)[match($lang){'ru'=>0,'uk','ua'=>1,default=>2}];
            $url=static fn($n)=>$e($base.'&research='.$n.'&view='.(in_array($n,[50,73],true)?'history':'site'));
            $ordered[50]=$t('Ключевые слова|Ключові слова|Keywords');
            $ordered[73]=$t('Мониторинг видимости в ИИ|Моніторинг видимості в ШІ|AI visibility monitoring');
            $title=$ordered[$id];
        }else{
            $s=new Reports($host,$num('market'),$num('device'),$num('term'),$num('rival'),$num('depth',10),$lang);
            [$headers,$rows,$note]=$s->report($id);
            $plans=Requests::plan($s,$id,$catalog);
            $t=$s->t(...);
            $url=fn($n)=>$e($base.'&'.http_build_query(['research'=>$n,'market'=>$s->market,'device'=>$s->device,'term'=>$s->q,'rival'=>$s->rival,'depth'=>$s->depth]));
            $title=$catalog[$id][$lang];
            $visible=[];
            $select=static function($name,$label,$values,$current)use($e,$t,&$visible){
                $visible[$name]=true;
                echo '<label>',$e($t($label)),'<select name="',$e($name),'">';
                foreach($values as $key=>$value)echo '<option value="',$key,'"',$key===$current?' selected':'','>',$e($value),'</option>';
                echo '</select></label>';
            };
            $order=array_keys($ordered);
            $at=array_search($id,$order,true);
            [$about,$fixLabel]=Help::labels($lang);
            $fix=$id===80?$s->reviewAdvice($rows):Help::fix($s,$id,$rows);
            $reference=static fn(int $dest)=>$url($dest).match($dest){
                50=>$id===90?'#comparison-row-'.($s->q+1):'#report-results',56=>'#latest-demand',default=>'#report-results'
            };
            $term=$s->ideas[$s->q]['keyword'];
            $source=$id>=81?'Groq · '.$t('локальный расчёт без модели|локальний розрахунок без моделі|local rules without model'):'DataForSEO · '.$t('пример данных|приклад даних|sample data');
            $tableRows=$rows;
        }
        if(PHP_SAPI!=='cli'){
            require_once __DIR__.'/../Ui/Grid.php';
            require_once __DIR__.'/../Ui/ProjectBar.php';
            $options=\AIVisiory\Ui\ProjectBar::options($connection,$who['tenant_id'],$who['user_id'],$project);
            $bar=\AIVisiory\Ui\ProjectBar::render($options,$project,$lang,'research',$id,history:$private);
            if(!$private){
                $baseParams=['view'=>'demo','lang'=>$lang,'project_id'=>$project,'research'=>$id,'market'=>$s->market,'device'=>$s->device,'term'=>$s->q,'rival'=>$s->rival,'depth'=>$s->depth];
                if(isset($params['version'])&&is_scalar($params['version']))$baseParams['version']=(int)$params['version'];
                [$tableRows,$tools]=\AIVisiory\Ui\Grid::computed($connection,$params,$lang,array_map($t,$headers),$rows,$baseParams);
            }
        }
        ?>
<!doctype html>
<html lang="<?=$lang?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$e($title)?> · AIVisiory</title>
<link rel="stylesheet" href="/aivisiory/assets/css/research.css">
<script defer src="/aivisiory/assets/js/research-page.js"></script>
<?php if(!$private):?><script defer src="/aivisiory/assets/js/report-csv.js"></script>
<script defer src="/aivisiory/assets/js/research.js"></script><?php endif?><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script><link rel="stylesheet" href="/aivisiory/assets/css/grid.css"></head>
<body>
<a class="skip-report" href="#research-main"><?=$t('К содержанию|До вмісту|Skip to content')?></a>
<aside><a class="brand" href="<?=$e($base)?>">AIVisiory<span>.</span></a>
<a class="back" href="<?=$e($base)?>">← <?=$t('К проекту|До проєкту|Back to project')?></a>
<details id="research-menu" open><summary><?=$t('Меню сервисов|Меню сервісів|Service menu')?></summary>
<nav aria-label="<?=$t('Сервисы|Сервіси|Services')?>">
<?php foreach(Menu::groups($lang) as [$group,,$ids]): if(!$ids)continue;?>
<details <?=in_array($id,$ids,true)?'open':''?>><summary><?=$e($group)?></summary>
<?php foreach($ids as $n):?>
<a href="<?=$url($n)?>" <?=$id===$n?'aria-current="page"':''?>><small><?=$n?></small> <?=$e($ordered[$n])?></a>
<?php endforeach?></details><?php endforeach?></nav></details></aside>
<main id="research-main" tabindex="-1"><?=$bar?>
<?php if($private):?>
<header id="report-context"><b><?=$e($host)?></b><a href="<?=$e($liveLink)?>"><?=$t('Отчёт сайта|Звіт сайту|Site report')?> →</a></header>
<h1><?=$e($title)?></h1>
<p class="page-purpose"><?=$id===50?$t('Сравните загруженные списки и откройте запросы нужной версии.|Порівняйте завантажені списки й відкрийте запити потрібної версії.|Review uploads and open the keywords in a saved version.'):
    $t('Проверьте, в каких сохранённых ответах упоминался ваш домен и как часто он служил источником.|Перевірте, у яких збережених відповідях згадували ваш домен і як часто він був джерелом.|Review which saved answers mention your domain and how often they cite it.')?></p>
<?php require __DIR__.'/HistoryView.php';?>
</main></body></html>
<?php return;endif?>
<header id="report-context" data-date="2026-11-28" data-project="<?=$project?>"><b><?=$e($host)?></b><span><?=$history===null?'DEMO · 28.11.2026':$t('Личные данные и пример DEMO|Приватні дані та приклад DEMO|Private data and DEMO example')?></span></header>
<h1><?=$e($title)?></h1><div id="report-about" role="note" aria-label="<?=$e($about)?>"><p class="page-purpose"><?=$e(Help::about($lang,$id))?></p>
<details><summary><?=$t('Как пользоваться примером|Як користуватися прикладом|How to use the sample')?></summary>
<p><?=$t('Измените фильтры и нажмите «Показать». Сверьте вывод с таблицей. В CSV попадут применённые фильтры и строки текущей страницы.|Змініть фільтри й натисніть «Показати». Звірте висновок з таблицею. CSV містить застосовані фільтри й рядки поточної сторінки.|Change the filters and select Show. Compare the insight with the table. The CSV includes applied filters and rows on this page.')?></p></details></div>
<?php if($liveLink):?><div class="study-focus"><a href="<?=$e($liveLink)?>"><?=$t('Анализировать свой сайт|Аналізувати свій сайт|Analyze my site')?> · <?=$e($host)?> →</a>
<p><?=$t('Ниже показан пример. Для отчёта по своему домену откройте анализ проекта.|Нижче наведено приклад. Для свого домену відкрийте аналіз проєкту.|The sample below is illustrative. Open project analysis for your domain.')?></p></div><?php endif?>
<?php if(in_array($id,[44,45,46,47,50,57,73],true)) SerpPanel::show($project,$host,$lang); ?>
<?php if($history!==null)require __DIR__.'/HistoryView.php'; ?>
<?php if($history!==null):?><h2 class="sample-title"><?=$t('Пример отчёта|Приклад звіту|Sample report')?> · DEMO · 28.11.2026</h2><?php endif?>
<p id="report-source"><?=$source?> · <?=$t('Данные вымышлены. Запросы и списания отключены.|Дані вигадані. Запити та списання вимкнено.|Synthetic data. Requests and charges disabled.')?></p>
<?php SandboxFeed::display($id,$t); ?>

<form id="report-filters" method="get" action="/aivisiory/analysis-workspace">
<input type="hidden" name="project_id" value="<?=$project?>"><input type="hidden" name="lang" value="<?=$lang?>">
<?php
$select('research','Сервис|Сервіс|Service',$ordered,$id);
if(in_array($id,[44,45,46,56,57,71,84,85,87,90],true))$select('term','Запрос|Запит|Keyword',array_column($s->ideas,'keyword'),$s->q);
if(in_array($id,[49,50,51,65,66,76,77,82,83,89,90,91,92],true))$select('rival','Конкурент|Конкурент|Competitor',Sample::RIVALS,$s->rival);
if(($id<=59&&!in_array($id,[45,54,55]))||in_array($id,[72,73,75,76,77,78,79,80,82,83,86,87,89,90,91,92]))$select('market','Город|Місто|City',['Seattle','Portland'],$s->market);
if(($id<=51&&$id!==45)||in_array($id,[57,58,59,72,73,75,76,77,82,83,86,87,89,90,91,92]))$select('device','Устройство|Пристрій|Device',Sample::DEVICES,$s->device);
// Preserve the last selection through services that do not expose that control.
$remember=['term'=>$s->q,'rival'=>$s->rival,'market'=>$s->market,'device'=>$s->device,'depth'=>$s->depth];
if($id===46)$select('depth','TOP',[10=>10,20=>20,100=>100],$s->depth);
foreach(array_diff_key($remember,$visible) as $name=>$value)
    echo '<input type="hidden" name="',$name,'" value="',$value,'">';
?>
<button type="submit"><?=$t('Показать|Показати|Show')?></button>
<button type="button" id="undo-filters" hidden><?=$t('Отменить изменения фильтров|Скасувати зміни фільтрів|Undo filter changes')?></button>
<p id="filter-status" role="status" aria-atomic="true"></p>
</form>
<section id="report-results" aria-describedby="filter-status">
<?php $insight=Insights::panel($s,$id,$rows); ?>
<?=ReportOverview::sample($id,$headers,$rows,$t,$insight[2]??$fix)?>
<?php if($tableRows): $firstRow=reset($tableRows); ?>
<details class="v-preview"><summary><?=$t('Первая строка после сортировки|Перший рядок після сортування|First row after sorting')?></summary>
 <a href="#report-table">DEMO · <?=$t('Первая строка выборки|Перший рядок вибірки|First row on this page')?> ↓</a>
 <dl><?php foreach(array_slice($firstRow,0,4) as $column=>$value):?>
 <div><dt><?=$e($t($headers[$column]))?></dt><dd><?=$e($value)?></dd></div>
 <?php endforeach?></dl>
</details>
<?php endif?>
<div class="v-jumps">
 <a href="#report-table"><?=$t('Строк на странице|Рядків на сторінці|Rows on page')?><b><?=count($tableRows)?> / <?=count($rows)?></b></a>
 <?php if($insight):?><a href="#project-insight"><?=$t('Выводы|Висновки|Insights')?><b><?=$e($insight[0])?> ↓</b></a><?php endif?>
 <?php if($fix!==null):?><a href="#report-fix"><?=$e($fixLabel)?><b><?=$t('К советам|До порад|View advice')?> ↓</b></a><?php endif?>
</div>
<?=$tools?>
<div class="bar"><h2><?=$t('Результаты|Результати|Results')?> · <?=count($rows)?></h2>
<button type="button" id="download" aria-describedby="filter-status" data-file="demo-<?=$id?>">↓ CSV</button></div>
<?php if($note!==''):?><p><?=$e($note)?></p><?php endif?>
<div class="scroll" id="report-table" tabindex="0" role="region" aria-label="<?=$e($title)?>">
<table><thead><tr><?php foreach($headers as $h):?><th scope="col"><?=$e($t($h))?></th><?php endforeach?></tr></thead>
<tbody><?php foreach($tableRows as $original=>$row): $rowNumber=$original+1;
$anchor=match(true){
    $id>=81=>'advice-row-'.$rowNumber,
    $id===50=>'comparison-row-'.$rowNumber,
    $id===56&&$rowNumber===count($rows)=>'latest-demand',
    default=>null
};?><tr<?php if($anchor):?> id="<?=$anchor?>" tabindex="-1"<?php endif?>><?php foreach($row as $v):?><td><?=$e($v)?></td><?php endforeach?></tr><?php endforeach?></tbody></table>
</div>
<?php if(!$rows):?><p><?=$t('Совпадений нет|Збігів немає|No matches')?></p><?php endif?>
</section>
<?php if($insight): ?>
<section id="project-insight" aria-labelledby="insight-title">
<h2 id="insight-title"><?=$e($insight[0])?> · DEMO</h2>
<p><?=$e($insight[2])?></p>
<?php if($insight[1]):?><ul><?php foreach($insight[1] as $line):?><li><?=$e($line)?></li><?php endforeach?></ul>
<?php else:?><p><?=$t('Нет данных|Немає даних|No data')?></p><?php endif?>
</section>
<?php endif?>
<?php if($id===50)require __DIR__."/KeywordsView.php"; if($id===73)require __DIR__."/GeoView.php"; ?>
<?php if($fix!==null):?><section class="remedy" id="report-fix"><h2><?=$e($fixLabel)?></h2><p><?=$e($fix)?></p></section><?php endif?>
<?php if($id>=81): [$sourceId,,$hint]=AdviceEvidence::guide($id); ?>
<section class="remedy"><h2><?=$t('Как проверить вывод|Як перевірити висновок|How to verify')?></h2>
<p><?=$e($t($hint))?></p>
<a href="<?=$reference($sourceId)?>"><?=$e($catalog[$sourceId][$lang])?> →</a>
<?php $example=AdviceEvidence::example($plans[0]); ?>
<?php if ($example['rows']): ?>
<p><?=$t('Демопример без вызова ИИ. Проверьте первую строку таблицы.|Демоприклад без виклику ШІ. Перевірте перший рядок таблиці.|Offline example without AI. Check the first row in the table.')?>
<?php foreach ($example['rows'] as $number=>$row): ?>
<a href="#advice-row-<?=$number?>"><?=$t('Строка|Рядок|Row')?> <?=$number?> →</a>
<?php endforeach?></p>
<?php else: ?>
<p><?=$t('Недостаточно данных для проверки.|Недостатньо даних для перевірки.|Insufficient data to verify.')?></p>
<?php endif?>
</section>
<?php endif?>
<?php if($id===85):?>
<section><h2><?=$t('Проверка текста|Перевірка тексту|Draft check')?></h2>
<label>H1<input id="headline" maxlength="160" value="<?=$e(ucfirst($term))?>"></label>
<label><?=$t('Текст · подзаголовки с ##|Текст · підзаголовки з ##|Text · use ## for headings')?>
<textarea id="draft" rows="7" maxlength="20000" data-keyword="<?=$e($term)?>">## Velo&#10;<?=$e(ucfirst($term))?></textarea></label>
<output id="feedback" aria-live="polite"></output></section>
<?php elseif($id===90):?>
<section><h2><?=$t('Вопрос по проекту|Запитання про проєкт|Ask about project')?></h2>
<div id="dialog" role="log"></div>
<?php
$demand=$s->report(56)[1];
$latest=$demand[array_key_last($demand)]??['—','—'];
$answers=[
    ['Позиция|Позиція|Rank',$term.' · #'.$s->ranks[$host][$s->q],50],
    ['Спрос|Попит|Demand',$term.' · '.$latest[1].' / '.$latest[0],56],
    ['Конкурент|Конкурент|Competitor',$s->competitor.' · '.$term.' · #'.$s->ranks[$s->competitor][$s->q],50],
    ['Ссылки|Посилання|Links',$host.' · '.count($s->report(60)[1]),60]
];
foreach($answers as [$label,$answer,$dest]):?>
<button type="button" data-answer="<?=$e($answer)?>" data-source="<?=$reference($dest)?>"><?=$t($label)?></button>
<?php endforeach?>
<label><?=$t('Вопрос|Питання|Question')?><input id="question" maxlength="200"></label>
<button type="button" id="ask"><?=$t('Спросить|Запитати|Ask')?></button>
</section>
<?php endif?>
<details class="about"><summary><?=$t('План API · без отправки|План API · без надсилання|API plan · not sent')?></summary>
<?php foreach(array_count_values(array_map(static fn($plan)=>parse_url($plan['url']??$plan['endpoint'],PHP_URL_PATH),$plans)) as $path=>$count):?>
<p><?=$e($path)?> × <?=$count?></p>
<?php endforeach?></details>
<footer><a href="<?=$url($order[($at+48)%49])?>">← <?=$t('Назад|Назад|Previous')?></a>
<span><?=$at+1?> / 49</span><a href="<?=$url($order[($at+1)%49])?>"><?=$t('Далее|Далі|Next')?> →</a></footer>
</main></body></html>
<?php
    }
}
