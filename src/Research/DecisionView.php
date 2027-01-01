<?php
declare(strict_types=1);
use AIVisiory\Research\{DecisionLab,Study};
use AIVisiory\Security\Security;
use AIVisiory\Ui\ProjectBar;
use AIVisiory\Navigation\ClientRail;
require_once __DIR__.'/../Ui/ProjectBar.php';
require_once __DIR__.'/../Navigation/ClientRail.php';

$host=$active['hostname'];
$tr=static fn($text)=>explode('|',$text)[match($lang){'ru'=>0,'uk','ua'=>1,default=>2}];
$e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$base='/aivisiory/analysis-workspace?project_id='.$project.'&lang='.$lang;
$link=$base.'&study='.$type;
$test=getenv('AIVISIORY_ENV')==='test'&&getenv('AIVISIORY_DISPOSABLE_DB')==='YES';
$version=isset($_GET['version'])?$integer('version'):0;
$before=isset($_GET['before'])?$integer('before'):0;
if(isset($_GET['versions_fragment'])&&($_SERVER['REQUEST_METHOD']!=='GET'||$_GET['versions_fragment']!=='1'))
    throw new InvalidArgumentException('INVALID_REQUEST');
$versionsBase=['project_id'=>$project,'lang'=>$lang,'study'=>$type]+($version?['version'=>$version]:[])+($before?['before'=>$before]:[]);
if(isset($_GET['versions_fragment'])){
    session_write_close();
    echo $store->versionTable($type,$before,$_GET,$lang,$versionsBase);
    return;
}
[, $saved]=$store->decisions($type,$version,$before,false);
$error=false;
$failure=null;
$source='';
if($historyPost){
    Security::requireCsrf($_POST['csrf']??null);
    if(!$test)throw new RuntimeException('FORBIDDEN');
    try{
        $source=is_string($_POST['rows']??null)?$_POST['rows']:'';
        if(strlen($source)>500000)throw new InvalidArgumentException();
        $input=json_decode($source,true,8,JSON_THROW_ON_ERROR);
        if(!is_array($input)||!str_starts_with(ltrim($source),'['))throw new InvalidArgumentException();
        $new=$store->saveDecision($type,$input);
        header('Location: '.$link.'&version='.$new.'#decision-result',true,303);exit;
    }catch(JsonException|InvalidArgumentException $failure){
        $error=true;http_response_code(422);
    }
}
$title=$tr(DecisionLab::NAMES[$type]);
$rows=$saved['rows']??($test?DecisionLab::sample($type,$host):[]);
if($saved){
    $keys=DecisionLab::sample($type,$host)[0];
    foreach($rows as &$observation){
        $ordered=[];
        foreach($keys as $key=>$_)$ordered[$key]=$observation[$key]??null;
        $observation=$ordered;
    }
    unset($observation);
}
// Older saved imports can contain duplicates accepted before URL normalization.
$report=null;
if($rows&&!$error){
    try{$report=DecisionLab::run($type,$host,$rows,$lang);}
    catch(InvalidArgumentException $failure){$error=true;}
}
if($error){
    $reason=match($failure->getMessage()){
        'SAME_PAGE'=>$tr('Укажите две разные страницы.|Укажіть дві різні сторінки.|Choose two different pages.'),
        'DUPLICATE_ROW'=>$tr('Повтор записи. Удалите дубль или исправьте данные.|Повтор запису. Видаліть дублікат або виправте дані.|Duplicate entry. Remove it or correct the data.'),
        'PROJECT_URL'=>$tr('Укажите полный URL без # на сайте |Укажіть повну URL без # на сайті |Enter a full URL without # on ').$host,
        'EXTERNAL_URL'=>$tr('Проверьте внешний URL. Уберите #.|Перевірте зовнішню URL. Видаліть #.|Check the external URL and remove #.'),
        default=>$failure instanceof JsonException?$tr('Проверьте синтаксис JSON.|Перевірте синтаксис JSON.|Check the JSON syntax.'):''
    };
    if($reason!==''&&$failure instanceof InvalidArgumentException&&$failure->getCode()>0)
        $reason=$tr('Строка |Рядок |Row ').$failure->getCode().' · '.$reason;
}
if(!$historyPost)$source=json_encode($rows,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$bar=ProjectBar::render(ProjectBar::options($db,$id['tenant_id'],$id['user_id'],$project),$project,$lang,'study',$type);
$versionTable=$store->versionTable($type,$before,$_GET,$lang,$versionsBase);
?>
<!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$e($title)?> · AIVisiory</title>
<link rel="stylesheet" href="/aivisiory/assets/css/study.css">
<link rel="stylesheet" href="/aivisiory/assets/css/cabinet.css">
<link rel="stylesheet" href="/aivisiory/assets/css/vision.css">
<script defer src="/aivisiory/assets/js/cabinet.js"></script>
<script defer src="/aivisiory/assets/js/vision.js"></script>
<script defer src="/aivisiory/assets/js/decisions.js"></script>
</head><body class="study-client"><?=ClientRail::html('study',$lang,$project,$host)?>
<header><a href="<?=$e($base)?>#project-decisions">← <?=$e($host)?></a> · AIVisiory</header>
<main id="decisions"><?=$bar?>
<form method="get"><input type="hidden" name="project_id" value="<?=$project?>"><input type="hidden" name="lang" value="<?=$e($lang)?>">
<label><?=$tr('Вопрос|Питання|Question')?> <select name="study">
<?php foreach(DecisionLab::NAMES+Study::TYPES as $k=>$name):?><option value="<?=$k?>" <?=$k===$type?'selected':''?>><?=$tr($name)?></option><?php endforeach?>
</select></label> <button><?=$tr('Открыть|Відкрити|Open')?></button></form>
<h1><?=$title?></h1><p class="page-purpose"><?=$tr(DecisionLab::HELP[$type])?></p>
<?php if($test):?>
<p class="notice"><?=$version?$tr('Тестовый импорт|Тестовий імпорт|Test import').' #'.$version:'DEMO · '.$tr('Вымышленные данные|Вигадані дані|Fictional observations')?> · <?=$tr('Без запросов к API и списаний.|Без запитів до API та списань.|No API calls or charges.')?></p>
<?php if($error):?><p role="alert"><?=$reason!==''?$e($reason):$tr('Расчёт не сохранён. Проверьте поля, адреса проекта, даты и дубли. До 100 строк одного периода.|Розрахунок не збережено. Перевірте поля, адреси, дати й дублікати. До 100 рядків одного періоду.|Not saved. Check fields, project URLs, dates and duplicates. Up to 100 rows for one period.')?></p><?php endif?>
<details class="panel" id="edit-input" <?=$error?'open':''?>><summary><?=$tr('Изменить данные и пересчитать|Змінити дані й перерахувати|Edit and recalculate')?></summary>
<form method="post" action="<?=$e($link)?>"><input type="hidden" name="csrf" value="<?=$e(Security::csrfToken())?>">
<div id="decision-fields" data-shape="<?=$e(json_encode(DecisionLab::sample($type,$host)[0],JSON_THROW_ON_ERROR))?>"></div><label id="decision-json">JSON · <?=$tr('до 100 записей|до 100 записів|up to 100 records')?><textarea name="rows" required rows="12" maxlength="500000"><?=$e($source)?></textarea></label>
<button><?=$tr('Рассчитать и сохранить|Розрахувати й зберегти|Calculate and save')?></button></form></details>
<?php elseif(!$report):?><p role="status"><?=$tr('Приём заказов закрыт до проверки оплаты. Списаний нет.|Прийом замовлень закрито до перевірки оплати. Списань немає.|Orders are closed pending payment verification. No charge.')?></p><?php endif?>
<?php if($report):?>
<section id="decision-result" tabindex="-1"><h2><?=$tr('Результат|Результат|Result')?> · <?=$e($report['date'])?></h2>
<?php if($report['periods']):?><p><?=$tr('Сравниваемые периоды|Періоди порівняння|Compared periods')?> · <?=$e(implode(' / ',$report['periods']))?></p><?php endif?>
<?php if($report['total']!==null):?><p class="notice"><?=$tr('Изменение заявок по введённым строкам|Зміна заявок за введеними рядками|Lead change across supplied rows')?> <strong><?=$report['total']?></strong></p><?php endif?>
<?php foreach($report['items'] as $i=>$item):?><article class="panel" data-decision><h3><?=$i+1?> · <?=$e($item['url'])?></h3>
<p><?=$e($item['fact'])?></p><p><strong><?=$tr('Следующий шаг|Наступний крок|Next step')?></strong> · <?=$e($item['action'])?></p>
<?php if(isset($item['schema'])):?><details><summary><?=$tr('Черновик разметки WebPage|Чернетка розмітки WebPage|Draft WebPage markup')?></summary>
<p><?=$tr('Сверьте заголовок с видимым текстом. Проверьте, нет ли этой разметки на странице.|Звірте заголовок з текстом. Перевірте наявну розмітку.|Match the title to visible content. Check existing markup before adding.')?></p>
<textarea readonly rows="7" aria-label="JSON-LD"><?=$e($item['schema'])?></textarea></details><?php endif?>
</article><?php endforeach?>
</section>
<?php if(count($rows)>10):?><button type="button" id="decision-more" hidden><?=$tr('Показать ещё|Показати ще|Show more')?></button><?php endif?>
<?php endif?>
<section class="panel"><h2><?=$tr('История расчётов|Історія розрахунків|Calculation history')?></h2>
<?=$versionTable?>
<?php if($before||$version):?><a href="<?=$e($link)?>"><?=$tr('К началу|До початку|Back to start')?></a><?php endif?></section>
</main></body></html>
