<?php
declare(strict_types=1);
use AIVisiory\Security\Security;
use AIVisiory\Ui\{CheckScore,ProjectBar};
require_once __DIR__.'/../Ui/CheckScore.php';
use AIVisiory\Seo\ProjectPlan;
use AIVisiory\ServiceWorkbench\{ServiceJourney,Store as ServiceStore,Catalog as ServiceCatalog};
require_once __DIR__.'/../ServiceWorkbench/ServiceJourney.php';
require_once __DIR__.'/IssueLinks.php';
require_once __DIR__.'/ProjectPlan.php';
require_once __DIR__.'/../Google/ProjectReports.php';
require_once __DIR__.'/../Db.php';

if ($_SERVER['REQUEST_METHOD']!=='GET') { header('Allow: GET'); http_response_code(405); exit; }
$project=filter_var($_GET['project_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$filter=$_GET['filter']??'open';
$search=$_GET['search']??'';
$sort=$_GET['sort']??'priority';
$fragment=($_GET['plan_fragment']??'')==='1';
$blocks=filter_var($_GET['blocks']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>5]]);
$page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT);
$tr=static fn($ru,$uk,$en)=>match($lang){'ru'=>$ru,'uk'=>$uk,default=>$en};
$e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$title=$tr('SEO-план проекта','SEO-план проєкту','Project SEO plan');
$statuses=[
 'NOT_STARTED'=>$tr('Не начато','Не розпочато','Not started'),
 'IN_PROGRESS'=>$tr('В работе','У роботі','In progress'),
 'DONE'=>$tr('Отмечено выполненным','Позначено виконаним','Marked done'),
 'DISMISSED'=>$tr('Отложено','Відкладено','Dismissed')
];
$tabs=['open'=>$tr('Открытые','Відкриті','Open'),'late'=>$tr('Просрочено','Прострочено','Overdue')]+$statuses+
 ['pending'=>$tr('Ждут проверки','Очікують перевірки','Awaiting recheck'),'retry'=>$tr('Нужна доработка','Потрібне доопрацювання','Needs another fix')]+
 ['fixed'=>$tr('Подтверждено','Підтверджено','Verified fixes'),'all'=>$tr('Все задачи','Усі завдання','All tasks')];
$priorities=['critical'=>$tr('Критический','Критичний','Critical'),'high'=>$tr('Высокий','Високий','High'),
 'medium'=>$tr('Средний','Середній','Medium'),'low'=>$tr('Низкий','Низький','Low')];
if (!$blocks||!$project||!is_string($filter)||!isset($tabs[$filter])||!is_string($search)||strlen($search)>512||
    !mb_check_encoding($search,'UTF-8')||preg_match('/\p{Cc}/u',$search)||
    (isset($_GET['plan_fragment'])&&(!$fragment||$blocks!==1))||
    !in_array($sort,['date','priority'],true)||!$page||$page<1) { http_response_code(422); exit; }
try {
 $identity=Security::requireIdentity($_SESSION);
 if($fragment)session_write_close();
 $plan=new ProjectPlan($db,$identity['tenant_id'],$project,$identity['user_id']);
 $data=$fragment?$plan->listPage($filter,trim($search),$sort,$page):$plan->read($filter,trim($search),$sort,$page,$blocks);
 if(!$fragment)$recent=ServiceStore::page($db,$identity['tenant_id'],$identity['user_id'],$project);
 $from=filter_var($_GET['from_report']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $source=$from?ServiceStore::get($db,$identity['tenant_id'],$identity['user_id'],$project,$from):null;
 $step=!$fragment&&$source&&ServiceJourney::group($source['service_id'])?ServiceJourney::guide($source['result'],$lang):null;
} catch (Throwable $err) {
 $code=$err->getMessage()==='LOCAL_REPORT_NOT_FOUND'?404:Security::errorCode($err);
 http_response_code($code===500?503:$code);
 echo $tr('План недоступен. Проверьте доступ к проекту.','План недоступний. Перевірте доступ до проєкту.','Plan unavailable. Check project access.');
 exit;
}
$route='/aivisiory/seo-action-workspace';
$base=['lang'=>$lang,'project_id'=>$project];
$planBase=$base+['plan'=>1]+($from?['from_report'=>$from]:[]);
$link=static fn(array $params)=>$route.'?'.http_build_query($planBase+$params+['filter'=>$filter,'sort'=>$sort,'search'=>$search]);
$save=$tr('Сохранить','Зберегти','Save');
header('Content-Type: text/html; charset=utf-8');
if(!$fragment):
$count=$data['counts'];
?>
<!doctype html>
<html lang="<?=$lang?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?> · <?=$e($data['host'])?></title>
<link rel="stylesheet" href="/aivisiory/assets/css/project-plan.css">
<script defer src="/aivisiory/assets/js/seo-check-text.js"></script>
<script defer src="/aivisiory/assets/js/project-plan.js"></script><link rel="stylesheet" href="/aivisiory/assets/css/grid.css"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head>
<body><header><a href="/aivisiory/dashboard?<?=$e(http_build_query($base))?>">← AIVisiory</a> / <?=$e($data['host'])?></header>
<main>
<?=ProjectBar::render($projectOptions,$project,$lang,'plan')?>
<h1><?=$title?></h1>
<p><?=$tr('Мои задачи по последним отчётам','Мої завдання за останніми звітами','My tasks from the latest reports')?> ·
<?=$tr('Страниц в плане','Сторінок у плані','Pages covered')?> <b><?=$count['pages']-$count['missing']-$count['invalid']?> / <?=$count['pages']?></b>
<?php if($count['missing']):?> · <?=$tr('Без проверки','Без перевірки','Unchecked')?> <?=$count['missing']?><?php endif?>
<?php if($count['invalid']):?> · <?=$tr('Отчёт недоступен','Звіт недоступний','Unavailable report')?> <?=$count['invalid']?><?php endif?></p>
<?php
$audit='/aivisiory/analysis-workspace?'.http_build_query($base).($count['pages']?'#check-page':'#page-intake');
$next=match(true){
 $count['retry']>0=>'retry',
 $count['pending']>0=>'pending',
 $count['open']>0=>'open',
 $count['missing']+$count['invalid']>0=>'audit',
 $count['fixed']>0=>'fixed',
 default=>'audit'
};
$guide=[
 'audit'=>$tr('Выберите страницу и запустите анализ. Здесь появятся задачи по найденным проблемам.','Виберіть сторінку й запустіть аналіз. Тут з’являться завдання за виявленими проблемами.','Choose a page and run an audit to create tasks for issues found.'),
 'open'=>$tr('Начните с первой задачи. Внесите изменения на сайте, отметьте выполнение и проверьте страницу повторно.','Почніть із першого завдання. Внесіть зміни на сайті, позначте виконання й перевірте сторінку повторно.','Start with the first task. Edit your site, mark the task done and recheck the page.'),
 'pending'=>$tr('Вы отметили задачи выполненными. Повторная проверка покажет, исчезла ли проблема на сайте.','Ви позначили завдання виконаними. Повторна перевірка покаже, чи зникла проблема на сайті.','You marked tasks done. Recheck the page to see if the issue is gone.'),
 'retry'=>$tr('Проверка снова нашла ошибку. Убедитесь, что изменения опубликованы по нужному адресу.','Перевірка знову знайшла помилку. Переконайтеся, що зміни опубліковано за потрібною адресою.','The issue persists. Check that your changes are live at the right URL.'),
 'fixed'=>$tr('Сравните результаты двух проверок. Влияние на трафик оценивайте отдельно.','Порівняйте результати двох перевірок. Вплив на трафік оцінюйте окремо.','Compare the two checks. Assess traffic impact separately.')
];
$focus=in_array($filter,['pending','retry','fixed'],true)&&$data['total']?$filter:$next;
?>
<section class="plan-guide" data-next="<?=$next?>" data-guide="<?=$e(json_encode($guide,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))?>">
<strong><?=$tr('Следующий шаг','Наступний крок','Next step')?></strong>
<p><?=$guide[$focus]?></p>
<a data-audit href="<?=$e($audit)?>" <?=$focus!=='audit'?'hidden':''?>><?=$tr('Открыть аудит','Відкрити аудит','Open audit')?> →</a>
<?php foreach(array_unique([$next,'pending','retry','fixed']) as $key):if($key==='audit')continue;?>
<a data-focus="<?=$key?>" href="<?=$e($link(['filter'=>$key,'search'=>'']))?>" <?=$focus===$key&&($filter!==$focus||$search!=='')?'':'hidden'?>><?=$tabs[$key]?> · <?=$count[$key]?> →</a>
<?php endforeach?>
</section>
<?php if($recent['items']):
 $catalog=ServiceCatalog::all();
 $returnTo=static fn($rid)=>'/aivisiory/analysis-workspace?'.http_build_query($base+['service_report_id'=>$rid]).'#service-content';
?>
<section id="service-step" tabindex="-1">
<?php if($step):?>
<h2><?=$e(ServiceCatalog::title($source['service_id'],$lang,$catalog))?> · #<?=$from?></h2>
<?php if($source['page_url']):?><p><?=$e($source['page_url'])?></p><?php endif?>
<strong class="step-action"><?=$e($step['action'])?></strong>
<p><?=$e($step['tip'])?></p>
<a href="<?=$e($returnTo($from))?>"><?=$tr('Вернуться к отчёту','Повернутися до звіту','Back to report')?> →</a>
<?php endif?>
<details class="task-proof"><summary><?=$tr('Последние отчёты сервисов','Останні звіти сервісів','Recent service reports')?></summary>
<?php foreach($recent['items'] as $run):?>
<a href="<?=$e($returnTo($run['id']))?>"><?=$e(ServiceCatalog::title($run['service_id'],$lang,$catalog))?> · #<?=(int)$run['id']?> · <?=$e($run['created_at'])?></a>
<?php endforeach?>
</details></section>
<?php endif?>
<nav><?php foreach(['open','late','IN_PROGRESS','pending','fixed'] as $key):?>
<a href="<?=$e($link(['filter'=>$key,'search'=>'']))?>" data-tab="<?=$key?>" <?=$filter===$key?'aria-current="page"':''?>>
<?=$tabs[$key]?><strong><?=$count[$key]?></strong></a><?php endforeach?></nav>
<p class="muted"><?=$tr('«Подтверждено» учитывает только переход от ошибки к успешной проверке в двух последних HTML-отчётах. Сроки считаются по UTC.',
'«Підтверджено» враховує лише перехід від помилки до успіху в останніх двох HTML-звітах. Терміни за UTC.',
'Verified fixes require a failed check followed by a pass in the two latest HTML reports. Dates use UTC.')?></p>
<?php if($count['retry']):?>
<p class="retry"><a href="<?=$e($link(['filter'=>'retry','search'=>'']))?>"><?=$tabs['retry']?> · <?=$count['retry']?></a>
<?=$tr('После отметки о выполнении ошибка найдена снова. Задача также показана в открытых.','Після позначки про виконання помилку виявлено знову. Завдання також у відкритих.','A later check found the issue again. These tasks also appear in Open.')?></p>
<?php endif?>
<details id="plan-filters"<?=$search!==''||$sort!=='priority'?' open':''?>><summary><?=$tr('Поиск и сортировка','Пошук і сортування','Search and sort')?></summary>
<form class="filters" method="get" action="<?=$route?>">
<?php foreach($planBase as $k=>$v):?><input type="hidden" name="<?=$k?>" value="<?=$v?>"><?php endforeach?>
<label>URL<input type="search" name="search" maxlength="512" value="<?=$e($search)?>" placeholder="/catalog/" aria-controls="plan-results"></label>
<label><?=$tr('Показать','Показати','Show')?><select name="filter"><?php foreach($tabs as $k=>$v):?>
<option value="<?=$k?>" <?=$filter===$k?'selected':''?>><?=$v?></option><?php endforeach?></select></label>
<label><?=$tr('Сортировка','Сортування','Order by')?><select name="sort">
<option value="priority"><?=$tr('По приоритету','За пріоритетом','Priority')?></option>
<option value="date" <?=$sort==='date'?'selected':''?>><?=$tr('По сроку','За терміном','Due date')?></option></select></label>
<button><?=$tr('Применить','Застосувати','Apply')?></button></form></details>
<p role="status" id="feedback" data-ok="<?=$tr('Изменения сохранены','Зміни збережено','Changes saved')?>"
 data-conflict="<?=$tr('Данные изменились. Обновите план.','Дані змінилися. Оновіть план.','Data changed. Refresh the plan.')?>"
 data-error="<?=$tr('Сохранить не удалось. Проверьте дату и доступ.','Не вдалося зберегти. Перевірте дату й доступ.','Could not save. Check the date and your access.')?>"></p>
<p id="plan-status" role="status" aria-atomic="true"></p>
<?php endif?>
<div id="plan-results" data-project="<?=$project?>" data-lang="<?=$lang?>" data-filter="<?=$filter?>" data-search="<?=$e($search)?>" data-sort="<?=$sort?>" data-page="<?=$data['page']?>" data-total="<?=$data['total']?>" data-size="<?=ProjectPlan::SIZE?>">
<h2><?=$tabs[$filter]?> · <?=$data['total']?></h2>
<?php if(!$data['items']&&($search!==''||$filter!=='open')):?>
<p><?=$tr('Нет записей для этого отбора.','Немає записів для цього відбору.','No matching records.')?>
<a href="<?=$e($link(['filter'=>'all','search'=>'']))?>"><?=$tabs['all']?></a></p>
<?php endif?>
<?php foreach($data['items'] as $index=>$item):
 $id=$item['id'];
 $href=$route.'?'.http_build_query($base+['url_id'=>$item['uid'],'check_id'=>$item['check']]);
 $recheck=$href.'&finding='.rawurlencode($id).'#recheck-run';
 $href.=$filter==='fixed'?'&auto_verify=1&finding='.rawurlencode($id).'#verification':'#action-'.rawurlencode($id);
?>
<article id="task-<?=$item['uid']?>-<?=$e($id)?>" data-page="<?=$data['page']+intdiv($index,ProjectPlan::SIZE)?>">
<div><a href="<?=$e($href)?>"><?=$e($item['url'])?> →</a> <?=CheckScore::badge($item,$lang)?>
<?php if($filter==='fixed'):?>
<h3>✓ <span data-check-name="<?=$e($id)?>"><?=$e($id)?></span> · <?=$tabs['fixed']?></h3>
<dl class="plan-change">
<?php foreach(['before','after'] as $side):?>
<dt><?=$side==='before'?$tr('Было','Було','Before'):$tr('Стало','Стало','After')?> · <?=$e($side==='before'?$item['before_time']:$item['time'])?> UTC</dt>
<dd data-observation="<?=$e($id)?>"><?=$e($item[$side]===''?'—':$item[$side])?></dd>
<?php endforeach?>
</dl>
<details class="task-proof impact" data-before="<?=$e($item['before_time'])?>" data-after="<?=$e($item['time'])?>">
<summary><?=$tr('Что изменилось после исправления','Що змінилося після виправлення','What changed after the fix')?></summary>
<?php if(\AIVisiory\Google\ProjectReports::client()):?>
<a href="/aivisiory/analysis-workspace?google=1&amp;project_id=<?=$project?>&amp;lang=<?=$lang?>&amp;url_id=<?=$item['uid']?>&amp;fix_check=<?=$item['check']?>"><?=$tr('Сравнить по данным Google','Порівняти за даними Google','Compare using Google data')?> →</a>
<p><?=$tr('Выберите ресурс и нажмите «Сравнить после исправления» в отчёте.','Виберіть ресурс і натисніть «Порівняти після виправлення» у звіті.','Choose a resource and select Compare after a fix in its report.')?></p>
<?php endif?>
<p><?=$tr('Введите данные только для этой страницы. Возьмите одинаковые фильтры, событие конверсии и набор вопросов для одной модели ИИ. Значения остаются в этой вкладке до перезагрузки.','Введіть дані лише цієї сторінки. Використайте ті самі фільтри, подію конверсії та запитання для однієї моделі ШІ. Значення залишаться у вкладці до перезавантаження.','Use only this URL, identical filters, conversion event and questions for one AI model. Entries stay in this tab until reload.')?></p>
</details>
<?php else:?>
<h3 data-finding="<?=$e($id)?>"><?=$e($item['action'])?></h3>
<?php if(!$item['comparable']):?>
<p><?=$tr('Проверьте результат вручную. Для этой задачи нет автоматического подтверждения по двум HTML-отчётам.','Перевірте результат вручну. Для цього завдання немає автоматичного підтвердження за двома HTML-звітами.','Check this result manually. Two HTML reports cannot automatically verify this task.')?></p>
<?php endif?>
<p class="plan-impact" data-impact="<?=$e($id)?>" hidden></p>
<?php if($item['retry']):?><span class="tag critical" data-retry><?=$tabs['retry']?></span><?php endif?>
<span class="tag <?=$e($item['priority'])?>"><?=$e($priorities[$item['priority']]??$item['priority'])?></span>
<?php if($item['late']):?><span class="tag critical"><?=$tabs['late']?></span><?php endif?>
<?php if($item['outcome']==='STILL_PRESENT'):?><?=$tr('Ошибка сохраняется','Помилка залишається','Issue still present')?><?php endif?>
<?php if($item['outcome']==='REGRESSION'):?><?=$tr('Новая ошибка','Нова помилка','New issue')?><?php endif?>
<details class="task-proof"><summary><?=$tr('Что найдено и как проверить','Що виявлено та як перевірити','Evidence and verification')?></summary>
<p data-proof><?=$e($item['evidence'])?></p><p data-verify><?=$e($item['verification'])?></p></details>
<?=\AIVisiory\Seo\IssueLinks::html($id,(int)$project,(int)$item['uid'],$lang)?>
<small><?=$e($item['time'])?> UTC · <?=$e($id)?></small>
<?php if($item['status']==='DONE'):?>
<a class="plan-recheck" href="<?=$e($recheck)?>"><?=$tr('Перейти к повторной проверке','Перейти до повторної перевірки','Go to recheck')?> →</a>
<?php endif?>
<?php endif?></div>
<?php if($filter!=='fixed'):?>
<form method="post" action="/aivisiory/action-progress?lang=<?=$lang?>">
<?php foreach(['csrf'=>$csrf,'project_id'=>$project,'check_id'=>$item['check'],'url_id'=>$item['uid'],'finding_id'=>$id,'revision'=>$item['revision']] as $key=>$value):?>
<input type="hidden" name="<?=$key?>" value="<?=$e($value)?>"><?php endforeach?>
<label><?=$tr('Статус','Статус','Status')?><select name="status"><?php foreach($statuses as $key=>$text):?>
<option value="<?=$key?>" <?=$key===$item['status']?'selected':''?>><?=$text?></option><?php endforeach?></select></label>
<label><?=$tr('Срок','Термін','Due date')?><input type="date" min="1000-01-01" max="9999-12-31" name="due_on" value="<?=$e($item['due'])?>"></label>
<button><?=$save?></button><span role="alert"></span>
</form><?php endif?></article>
<?php endforeach?>
<footer><?php foreach([-1,$blocks] as $offset):
 $n=$data['page']+$offset;
 if($n>0&&$n<=$data['pages']):?><a rel="<?=$offset<0?'prev':'next'?>" href="<?=$e($link(['page'=>$n]))?>"><?=$offset<0?'← '.$tr('Назад','Назад','Previous'):$tr('Далее','Далі','Next').' →'?></a><?php endif;endforeach?>
<?php if($blocks<5&&$data['page']+$blocks<=$data['pages']):?>
<a class="grid-more" href="<?=$e($link(['page'=>$data['page'],'blocks'=>$blocks+1]))?>"><span aria-hidden="true">↓</span> <?=$tr('Показать ещё','Показати ще','Show more')?></a>
<?php endif?>
<?=min($data['pages'],$data['page']+$blocks-1)?> / <?=$data['pages']?></footer>
</div>
<?php if($fragment)return;?>
</main></body></html>
