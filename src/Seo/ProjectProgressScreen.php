<?php
declare(strict_types=1);

use AIVisiory\Ui\{Grid,ProjectBar};
use AIVisiory\Seo\ProjectProgress;
require_once __DIR__.'/ProjectProgress.php';

if($_SERVER['REQUEST_METHOD']!=='GET'){header('Allow: GET');http_response_code(405);exit;}
session_write_close();
$words=match($lang){
 'ru'=>['Изменения по страницам','Две последние сохранённые проверки для каждого адреса. Вверху страницы с наибольшим числом ошибок.',
   'Ошибки','Страница','Проверка','Предыдущая','Исправлено','Новые','Остались','Не проверены повторно',
   'Страниц','Сопоставимы','Открыть отчёт','Как читать сравнение',
   'Исправление засчитывается, когда та же проверка прошла успешно. В новых ошибках учитываются только проверки, которые раньше проходили. Прочерк означает, что данных для сравнения не хватает. Все даты указаны в UTC.',
   'Пока нет сохранённых проверок.','Поиск по URL','К анализу страниц','Обновить данные','Сравнение недоступно.'],
 'uk'=>['Зміни за сторінками','Дві останні збережені перевірки для кожної адреси. Вгорі сторінки з найбільшою кількістю помилок.',
   'Помилки','Сторінка','Перевірка','Попередня','Виправлено','Нові','Залишилися','Не перевірено повторно',
   'Сторінок','Зіставні','Відкрити звіт','Як читати порівняння',
   'Виправлення зараховується, коли та сама перевірка пройшла успішно. Нові помилки охоплюють лише перевірки, які раніше проходили. Риска означає, що для порівняння бракує даних. Усі дати вказані в UTC.',
   'Збережених перевірок поки немає.','Пошук за URL','До аналізу сторінок','Оновити дані','Порівняння недоступне.'],
 default=>['Changes by page','The two latest saved checks for each URL. Pages with the most issues appear first.',
   'Issues','Page','Latest check','Previous','Fixed','New','Remaining','Not rechecked',
   'Pages','Comparable','Open report','How to read this comparison',
   'A fix counts when the same check passes. New issues include only checks that passed previously. A dash indicates insufficient data. All times are UTC.',
   'No saved checks yet.','Search by URL','Analyze pages','Refresh data','Comparison unavailable.']
};
[$title,$description,$issues,$pageLabel,$checked,$before,$fixed,$new,$remaining,$removed,$pages,$comparable,$open,
 $about,$hint,$empty,$find,$go,$refresh,$failed]=$words;
$base=['lang'=>$lang,'project_id'=>$selected,'progress'=>1];
$path='/aivisiory/seo-action-workspace?';
$e=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$columns=compact('issues','checked','before','fixed','new','remaining','removed')+['url'=>$pageLabel];
try{
    $grid=Grid::live($_GET,$lang,25,$columns,'changes');
    $data=ProjectProgress::page($db,$identity['tenant_id'],$identity['user_id'],$selected,$grid,$_GET['changes_as_of']??null);
}catch(Throwable $error){
    http_response_code($error instanceof InvalidArgumentException?422:($error->getMessage()==='FORBIDDEN'?403:503));
    echo $failed;exit;
}
$summary=$data['items'][0]??[];
$stats='<div class="changes-summary">';
foreach([[$pages,$data['total']],[$comparable,$summary['comparable']??0],[$fixed,$summary['total_fixed']??'—'],
         [$new,$summary['total_new']??'—'],[$removed,$summary['total_removed']??'—']] as [$label,$value]){
    $stats.='<div><span>'.$label.'</span><strong>'.$e($value).'</strong></div>';
}
$stats.='</div>';
$rows='';
foreach($data['items'] as $row){
    $href=$path.http_build_query(['lang'=>$lang,'project_id'=>$selected,'url_id'=>$row['url_id'],'check_id'=>$row['run_id']]);
    $rows.='<tr data-row-id="'.(int)$row['url_id'].'"><td><a href="'.$e($href).'">'.$e($row['url']).'</a></td>';
    foreach(['issues','checked_at','before_at','fixed','new_issues','remaining','removed'] as $key){
        $value=$row[$key]??'—';
        $class=$value!=='—'&&is_numeric($value)&&$value>0?match($key){
            'issues','new_issues'=>'bad','fixed'=>'good',default=>''
        }:'';
        $rows.='<td class="'.$class.'">'.$e($value).'</td>';
    }
    $rows.='<td><a href="'.$e($href).'">'.$open.' →</a></td></tr>';
}
$html=$grid->liveTable($base+['changes_as_of'=>$data['cutoff']],$data['total'],$title,
    ['url'=>$pageLabel]+$columns+['action'=>$open],$rows,$empty,$find,$stats);
if($grid->fragment){echo $html;return;}
?>
<!doctype html><html lang="<?=$lang?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?> · <?=$e($data['host'])?></title>
<link rel="stylesheet" href="/aivisiory/assets/css/project-plan.css">
<link rel="stylesheet" href="/aivisiory/assets/css/grid.css">
<link rel="stylesheet" href="/aivisiory/assets/css/vision.css">
<link rel="stylesheet" href="/aivisiory/assets/css/page-changes.css">
<script defer src="/aivisiory/assets/js/vision.js"></script>
</head><body>
<header class="changes-breadcrumb"><a href="/aivisiory/dashboard?lang=<?=$lang?>&amp;project_id=<?=$selected?>">← AIVisiory</a> / <?=$e($data['host'])?></header>
<main><?=ProjectBar::render($projectOptions,$selected,$lang,'progress')?>
<h1><?=$title?></h1><p><?=$description?></p>
<details class="av-help-note" data-topic="progress"><summary><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="12" r="9.5"/><path d="M9 9a3 3 0 1 1 4.5 2.6c-1.2.7-1.5 1.4-1.5 2.4m0 2v1.5"/></svg><?=$about?></summary><p><?=$hint?></p></details>
<nav class="changes-links"><a href="/aivisiory/seo-preview?lang=<?=$lang?>&amp;project_id=<?=$selected?>"><?=$go?> →</a>
<a href="<?=$e($path.http_build_query($base))?>"><?=$refresh?></a></nav>
<?=$html?></main></body></html>
