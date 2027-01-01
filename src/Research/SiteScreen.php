<?php
declare(strict_types=1);
namespace AIVisiory\Research;
use AIVisiory\Security\Security;
use AIVisiory\Ui\{Grid,ProjectBar};
require_once __DIR__.'/ReportOverview.php';
require_once __DIR__.'/History.php';
require_once __DIR__.'/Help.php';
require_once __DIR__.'/SiteMetrics.php';
require_once __DIR__.'/ProjectSignals.php';
require_once __DIR__.'/../Ui/ProjectBar.php';
require_once __DIR__.'/../Ui/Grid.php';

final class SiteScreen
{
    public static function show(\PDO $db,array $who,int $project,string $host,string $lang,int $id,array $catalog,array $params):bool
    {
        $mode=$params['view']??'auto';
        $fragment=isset($params['site_fragment']);
        if($fragment&&($mode!=='site'||$params['site_fragment']!=='1'||($_SERVER['REQUEST_METHOD']??'')!=='GET'
           ||($params['site_blocks']??'1')!=='1'))throw new \InvalidArgumentException();
        if($fragment)session_write_close();
        if(!in_array($mode,['site','auto','demo'],true))throw new \InvalidArgumentException();
        if($mode==='demo'||($mode==='auto'&&isset($params['version'])))return false;
        $kind=SiteMetrics::source($id);
        $history=new History($db,$who['tenant_id'],$who['user_id'],$project,$host);
        $versions=$kind?$history->observations($kind):[];
        $snapshot=implode(',',array_column($versions,'id'));
        if($fragment&&isset($params['site_snapshot'])&&$params['site_snapshot']!==$snapshot){
            http_response_code(409);
            return true;
        }
        if($mode==='auto'&&!$versions)return false;
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $t=static fn($s)=>explode('|',$s)[['ru'=>0,'uk'=>1,'en'=>2][$lang]]??$s;
        $base=['project_id'=>$project,'lang'=>$lang];
        $route=$base+['research'=>$id,'view'=>'site'];
        $href=static fn($args)=>$e('?'.http_build_query($args));
        $options=ProjectBar::options($db,$who['tenant_id'],$who['user_id'],$project);
        if(!in_array($project,array_map('intval',array_column($options,'id')),true))throw new \RuntimeException('FORBIDDEN');
        $title=$catalog[$id][$lang];
        $plan='/aivisiory/seo-action-workspace?'.http_build_query($base+['plan'=>1]);
        $filter=$params['find']??'';
        if(!is_string($filter)||strlen($filter)>512||!mb_check_encoding($filter,'UTF-8')||preg_match('/\p{Cc}/u',$filter)
            ||!in_array($params['review']??'',['','0','1'],true))throw new \InvalidArgumentException();
        $filter=trim($filter);
        $only=($params['review']??'')==='1';
        $route+=['find'=>$filter,'review'=>(int)$only];
        $failure=false;
        if($kind){
            [$metric,,$risk]=SiteMetrics::guide($id);
            $outcomes=SiteMetrics::outcomes($risk);
            $outcome=$params['outcome']??'';
            if(!is_string($outcome)||!isset($outcomes[$outcome]))throw new \InvalidArgumentException();
            $route['outcome']=$outcome;
            $labels=[$t('Проверить|Перевірити|Review'),$t('Объект|Об’єкт|Item'),'URL',$t('Дата|Дата|Date'),$t($metric),$t('Прошлая дата|Минула дата|Previous date'),$t('Было|Було|Previous'),'Δ',$t('Основание|Підстава|Evidence'),$t('Следующий шаг|Наступний крок|Next action'),$t('Результат|Результат|Outcome')];
            try{$report=SiteMetrics::report($id,$versions,$filter,$only,$lang,$outcome,$db);}
            catch(\InvalidArgumentException){$failure=true;}
            if($fragment&&(!$versions||$failure))throw new \InvalidArgumentException();
            $rows=$report['rows']??[];
            $columns=[];
            foreach($labels as $k=>$label)$columns['c'.$k]=$label;
            $grid=new Grid($params,$lang,25,$columns,'site');
            if(!$fragment&&$grid->offset>=count($rows)&&$grid->page>1)
                $grid=new Grid(['site_page'=>1]+$params,$lang,25,$columns,'site');
            $visible=$grid->slice($db,$rows);
            $stats=[$t('Строки|Рядки|Rows')=>count($rows),$labels[0]=>$report['flags']??0,$t('Есть сравнение|Є порівняння|Comparable')=>$report['measured']??0];
            if($risk)$stats+=[$t('Улучшения|Покращення|Improved')=>$report['improved']??0,$t('Ухудшения|Погіршення|Worse')=>$report['worse']??0];
        }else{
            require_once __DIR__.'/../Seo/ProjectPlan.php';
            $choice=$params['answer']??'open';
            if(!in_array($choice,['open','late','fixed','IN_PROGRESS'],true))throw new \InvalidArgumentException();
            $tasks=new \AIVisiory\Seo\ProjectPlan($db,$who['tenant_id'],$project,$who['user_id']);
            if($fragment)$data=$tasks->listPage($choice,$filter,'priority',1);
            else{
                $data=$tasks->read($choice,$filter,'priority',1);
                $counts=$data['counts'];
                $stats=[$t('Страницы|Сторінки|Pages')=>$counts['pages'],$t('Нет проверки|Немає перевірки|Unchecked')=>$counts['missing'],
                    $t('Открыто|Відкрито|Open')=>$counts['open'],$t('Просрочено|Прострочено|Overdue')=>$counts['late'],$t('Подтверждено|Підтверджено|Verified fixes')=>$counts['fixed']];
            }
        }
        header('Content-Type: text/html; charset=utf-8');
        if(!$fragment):
        ?>
<!doctype html><html lang="<?=$lang?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$e($title)?> · <?=$e($host)?></title>
<link rel="stylesheet" href="/aivisiory/assets/css/grid.css"><link rel="stylesheet" href="/aivisiory/assets/css/site-report.css">
<link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script>
<script defer src="/aivisiory/assets/js/report-csv.js"></script><script defer src="/aivisiory/assets/js/site-report.js"></script>
<?php if($id===85):?><script defer src="/aivisiory/assets/js/research.js"></script><?php endif?></head>
<body class="v-site"><main><header id="report-context"><a class="back" href="<?=$href($base)?>">← AIVisiory</a><b><?=$e($host)?></b>
<?php if(in_array($id,[50,73],true)):?>
<a href="<?=$href($base+['research'=>$id,'view'=>'history'])?>"><?=$id===73?$t('История GEO|Історія GEO|GEO history'):$t('Мои запросы|Мої запити|My keywords')?></a>
<?php endif?>
<a href="<?=$href($base+['research'=>$id,'view'=>'demo'])?>"><?=$t('Открыть пример|Відкрити приклад|Open sample')?></a></header>
<?=ProjectBar::render($options,$project,$lang,'research',$id,true)?>
<div class="report-title"><div><h1><?=$e($title)?></h1><p class="page-purpose"><?=$e(Help::about($lang,$id))?></p></div>
<form class="line" method="get"><input type="hidden" name="project_id" value="<?=$project?>"><input type="hidden" name="lang" value="<?=$lang?>"><input type="hidden" name="view" value="site">
<label><?=$t('Инструмент|Інструмент|Tool')?> <select name="research"><?php foreach($catalog as $n=>$item):?><option value="<?=$n?>" <?=$id===$n?'selected':''?>><?=$e($item[$lang])?></option><?php endforeach?></select></label>
<button><?=$t('Открыть|Відкрити|Open')?></button></form>
</div>
<?php if($kind&&$versions&&!$failure):
$related=array_filter(array_keys($catalog),static fn($other)=>$other!==$id&&SiteMetrics::source($other)===$kind);
?>
<nav class="quick" aria-label="<?=$t('В отчёте|У звіті|Report navigation')?>">
<a href="#report-results"><?=$t('К результатам|До результатів|View results')?> ↓</a>
<a href="<?=$e($plan)?>"><?=$t('План проекта|План проєкту|Project plan')?></a>
<?php if($related):?><details><summary><?=$t('Ещё по этим данным|Ще за цими даними|More from this source')?></summary>
<?php foreach($related as $other):?><a href="<?=$href($base+['research'=>$other,'view'=>'site'])?>"><?=$e($catalog[$other][$lang])?></a><?php endforeach?>
</details><?php endif?></nav>
<?php endif?>
<?php if($id===87):?><p><?=$t('Для прогноза нужны 7 дней подряд по одному URL и рынку. Учитываются последние 7 загрузок. MAE показывает среднюю ошибку в визитах.|Для прогнозу потрібні 7 днів поспіль для однієї URL та ринку. Враховано останні 7 завантажень. MAE показує середню похибку у візитах.|Forecasts need 7 consecutive days for the same URL and market. The last 7 uploads are used. MAE is the mean absolute error in visits.')?></p><?php endif?>
<?php if(in_array($id,[44,45,46,47,50,57,73],true))SerpPanel::show($project,$host,$lang); ?>
<?php if($kind):?>
<?php if($kind<100):?>
<a class="primary" href="<?=$href($base+['study'=>$kind,'from_tool'=>$id,'open_import'=>1])?>#import"><?=$t('Загрузить данные|Завантажити дані|Import data')?> · <?=$e($t(Study::TYPES[$kind]))?></a>
<?php else:?>
<details id="import-signals" <?=!$versions||isset($params['invalid'])?'open':''?>><summary><?=$t('Загрузить измерения|Завантажити вимірювання|Import observations')?></summary>
<?php if(isset($params['invalid'])):?><p role="alert"><?=$t('Данные не сохранены. Проверьте заголовки, формат, домен и повторы.|Дані не збережено. Перевірте заголовки, формат, домен і повтори.|Not saved. Check headers, format, host and duplicates.')?></p><?php endif?>
<form method="post" enctype="multipart/form-data" action="<?=$href($base+['study'=>10,'signal'=>$id])?>">
<input type="hidden" name="csrf" value="<?=$e(Security::csrfToken())?>">
<p>CSV / TSV / JSON · 1 MiB · ≤ 1 000 · YYYY-MM-DD · URL = <?=$e($host)?></p>
<button type="button" id="template">CSV · <?=$t('Шаблон|Шаблон|Template')?></button> <code id="fields"><?=implode(',',ProjectSignals::fields($kind))?></code>
<p><?=$t('Один источник и период на рынок. Доли и индексы от 0 до 100. Флаги 0/1.|Одне джерело і період на ринок. Частки й індекси від 0 до 100. Прапорці 0/1.|Use consistent periods and sources per market. Scores 0–100. Flags 0/1.')?>
<?=match($kind){101=>'ownRank = 0 ('.$t('вне выборки|поза вибіркою|outside sample').')',105=>'tone: positive / neutral / negative / unknown',106=>'scope: domain / page',102,108=>'currency: USD, EUR, …',default=>''}?></p>
<label><?=$t('Источник и версия|Джерело та версія|Source and version')?> <input required name="label" maxlength="100"></label>
<label><?=$t('Файл|Файл|File')?> <input name="dataset" type="file" accept=".csv,.tsv,.json,.ndjson"></label>
<label><?=$t('Или вставьте строки с заголовком|Або вставте рядки із заголовком|Or paste rows including headers')?><textarea name="signals" rows="4"></textarea></label>
<button><?=$t('Сохранить и проверить|Зберегти й перевірити|Save and review')?></button></form></details>
<?php endif?>
<?php if(!$versions):?><section id="report-results"><h2><?=$t('Нет измерений для этого проекта|Немає вимірювань для цього проєкту|No observations for this project')?></h2>
<p><?=$t('Загрузите свои данные. Для сравнения нужны две даты при одинаковых условиях.|Завантажте свої дані. Для порівняння потрібні дві дати за однакових умов.|Import your data. Compare two dates under matching conditions.')?></p></section>
<?php elseif($failure):?><p role="alert"><?=$t('Противоречивые замеры за один день. Проверьте источник.|Суперечливі дані за день. Перевірте джерело.|Conflicting observations on the same day. Review the source.')?></p>
<?php else:?>
<p class="sources-note"><?=$t('Импорт клиента, без проверки поставщиком|Імпорт клієнта без перевірки постачальником|Client imports, not verified by provider')?> · <?php foreach($versions as $v):?> #<?=$v['id']?> <?=$e($v['label'])?> <?php endforeach?></p>
<?php endif;endif?>
<?php if($id===85):?>
<section id="editor"><h2><?=$t('Проверка черновика|Перевірка чернетки|Draft check')?></h2>
<p><?=$t('Текст остаётся в этой вкладке. Перед уходом скопируйте его.|Текст залишається у вкладці. Скопіюйте його перед виходом.|Text stays in this tab. Copy it before leaving.')?></p>
<label><?=$t('Целевой запрос|Цільовий запит|Target query')?> <input type="text" id="keyword" maxlength="180" value="<?=$e($versions[0]['rows'][0]['query']??'')?>"></label>
<label>H1 <input id="headline" maxlength="200"></label>
<label><?=$t('Текст · подзаголовки с ##|Текст · підзаголовки з ##|Text · use ## for headings')?><textarea id="draft" rows="8" maxlength="20000"></textarea></label>
<output id="feedback" aria-live="polite"></output></section>
<?php endif?>
<?php if(!$kind||($versions&&!$failure)):?>
<div class="metrics <?=$kind?'signal-stats':'plan-stats'?>"><?php foreach($stats as $label=>$value):?><div><?=$label?><strong><?=$value?></strong></div><?php endforeach?></div>
<section id="report-results">
<form method="get" class="line" id="site-filters"><?php foreach($base+['research'=>$id,'view'=>'site'] as $key=>$value):?><input type="hidden" name="<?=$key?>" value="<?=$value?>"><?php endforeach?>
<label><?=$kind?$t('Поиск по отчёту|Пошук у звіті|Search report'):'URL'?> <input name="find" type="search" maxlength="512" value="<?=$e($filter)?>" aria-controls="site-results"></label>
<?php if($kind):?>
<input type="hidden" name="site_sort" value="<?=$grid->sort?>"><input type="hidden" name="site_dir" value="<?=strtolower($grid->direction)?>">
<label><?=$t('Динамика|Динаміка|Change')?> <select name="outcome">
<?php foreach($outcomes as $key=>$label):?><option value="<?=$key?>" <?=$key===$outcome?'selected':''?>><?=$t($label)?></option><?php endforeach?>
</select></label>
<label><input type="checkbox" name="review" value="1" <?=$only?'checked':''?>> <?=$t('Только для проверки|Лише для перевірки|Flagged only')?></label>
<?php else:?><label><?=$t('Вопрос по проекту|Запитання про проєкт|Project question')?> <select name="answer">
<?php foreach(['open'=>'Что исправить?|Що виправити?|What needs fixing?','late'=>'Что просрочено?|Що прострочено?|What is overdue?','fixed'=>'Что исправлено повторной проверкой?|Що підтверджено перевіркою?|What fixes were verified?','IN_PROGRESS'=>'Что в работе?|Що в роботі?|What is in progress?'] as $key=>$name):?>
<option value="<?=$key?>" <?=$key===$choice?'selected':''?>><?=$t($name)?></option><?php endforeach?></select></label><?php endif?>
<button><?=$t('Показать|Показати|Show')?></button></form>
<p id="site-status" role="status" aria-atomic="true"></p>
<?php if(!$kind)echo ReportOverview::plan($counts,$t);?>
<?php endif;endif?>
<?php if(!$kind||($versions&&!$failure)):?>
<div id="site-results" data-project="<?=$project?>" data-tool="<?=$id?>" data-language="<?=$lang?>" data-snapshot="<?=$e($snapshot)?>"
 data-total="<?=$kind?count($rows):$data['total']?>" data-offset="<?=$kind?$grid->offset:0?>" data-size="25">
<?php if(!$kind):?>
<p><?=$t('По сохранённым проверкам, без вызова ИИ|За збереженими перевірками, без виклику ШІ|Saved audits, no model call')?> · <?=$data['total']?></p>
<?php foreach(array_slice($data['items'],0,5) as $item):?>
<article><b><?=$e($item['url'])?></b><p><?=$e($item['action']??$item['id'])?></p>
<small><?=$e($item['time'])?> · #<?=$item['check']?> · <?=$e($item['due']??'—')?>
<?php if($id===92&&isset($item['priority'])):?> · <?=$t('Предлагаемый срок|Пропонований строк|Suggested deadline')?> <?=gmdate('Y-m-d',strtotime($data['today'].' +'.match($item['priority']){'critical','high'=>30,'medium'=>60,default=>90}.' days UTC'))?><?php endif?></small></article>
<?php endforeach?>
<a id="tasks-link" href="<?=$e($plan.'&'.http_build_query(['filter'=>$choice,'search'=>$filter]))?>"><?=$t('Весь план и сроки|Увесь план і строки|Full plan and deadlines')?> →</a>
<?php else:?>
<?php if($fragment):?>
<div class="metrics signal-stats"><?php foreach($stats as $label=>$value):?><div><?=$label?><strong><?=$value?></strong></div><?php endforeach?></div>
<?php endif?>
<?php if($report['skipped']):?><p><?=$t('Без измерения или вне охвата|Без вимірювання або поза охопленням|Missing measurement or outside scope')?> · <?=$report['skipped']?></p><?php endif?>
<?php if($rows):?>
<?php $first=$rows[array_search(1,array_column($rows,0),true)?:0];
if($risk)foreach($rows as $candidate){
    if($candidate[7]*$risk>max(0,$first[7]*$risk)&&($id!==91||$first[1]===$candidate[1]))$first=$candidate;
}?>
<?=ReportOverview::site($report,$t,$risk,$t($metric),$first)?>
<p><?=$t('Изменение показателя само по себе не доказывает эффект правки.|Зміна показника сама собою не доводить ефект правки.|A change alone does not establish the effect of an edit.')?></p>
<p><?=$t('Δ = последнее значение минус предыдущее. Пропуск не равен нулю.|Δ = останнє значення мінус попереднє. Пропуск не дорівнює нулю.|Δ = latest minus previous. Missing values are not zero.')?></p>
<?=$grid->controls($route,count($rows))?>
<button type="button" class="layout-toggle" hidden aria-controls="site-table" data-cards="<?=$t('Показать карточки|Показати картки|Show cards')?>" data-table="<?=$t('Показать таблицу|Показати таблицю|Show table')?>"></button>
<div class="scroll" tabindex="0" role="region" aria-label="<?=$e($title)?>"><table id="site-table" role="table"><thead role="rowgroup"><tr role="row"><?php foreach($labels as $index=>$label):
$key='c'.$index;$active=$grid->sort===$key;$asc=$active&&$grid->direction==='ASC';
$target=$href($route+['site_sort'=>$key,'site_dir'=>$asc?'desc':'asc']);
?><th role="columnheader" scope="col" data-label="<?=$e($label)?>" <?=$active?'aria-sort="'.($asc?'ascending':'descending').'"':''?>><a data-site-sort="<?=$key?>" href="<?=$target?>#site_rows"><?=$e($label)?> <span aria-hidden="true"><?=$active?($asc?'↑':'↓'):'↕'?></span></a></th><?php endforeach?></tr></thead>
<tbody role="rowgroup"><?php foreach($visible as $row):?><tr role="row" class="<?=$row[0]?'flagged':'normal'?>"><?php foreach($row as $i=>$value):?><td role="cell" data-caption="<?=$e($labels[$i])?>"><?=$i===0?($value?$t('Да|Так|Yes'):$t('Нет|Ні|No')):$e($value??'—')?></td><?php endforeach?></tr><?php endforeach?></tbody></table></div>
<button type="button" id="export-visible"><?=$t('Видимые строки|Видимі рядки|Visible rows')?> · CSV</button>
<?php else:?><p><?=$t('Нет подходящих измерений. Проверьте фильтры и поля источника.|Немає відповідних даних. Перевірте фільтри й поля джерела.|No matching measurements. Check filters and source fields.')?></p>
<?php if($only||$filter!==''||$outcome!==''):?><a href="<?=$href($base+['research'=>$id,'view'=>'site'])?>#report-results"><?=$t('Сбросить фильтры|Скинути фільтри|Reset filters')?></a><?php endif?><?php endif?>
<?php endif?></div>
<?php if($fragment)return true;?>
</section>
<?php endif?>
</main></body></html>
<?php return true;
    }
}
