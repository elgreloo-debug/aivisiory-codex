<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Platform/PlatformAuth.php';
require_once __DIR__.'/../../src/Platform/OperationsReadModel.php';
require_once __DIR__.'/../../src/Navigation/Breadcrumbs.php';

use AIVisiory\Security\Security;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Platform\PlatformAuth;
use AIVisiory\Platform\{OperatorProjects,OperatorProjectView,OperationsGrid};
require_once __DIR__.'/../../src/Platform/OperatorProjects.php';
require_once __DIR__.'/../../src/Platform/OperatorProjectView.php';
use AIVisiory\Platform\OperationsReadModel;
use AIVisiory\Navigation\Breadcrumbs;

Security::headers();
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
session_name('AIVISIORY_PLATFORM');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$write=($_SERVER['REQUEST_METHOD']??'')==='POST'&&isset($_POST['assignment']);
if(!$write&&($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET');exit;}

$path=(string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
$view=basename(rtrim($path,'/'));
$access=[
 'users'=>['owner'],
 'projects'=>['owner','operator','auditor'],
 'services'=>['owner','operator','auditor'],
 'costs'=>['owner','auditor'],
 'billing'=>['owner','auditor'],
 'jobs'=>['owner','operator','auditor'],
 'security'=>['owner','auditor'],
 'audit'=>['owner','auditor'],
 'reports'=>['owner','operator','auditor'],
];
if(!isset($access[$view])){http_response_code(404);exit('Not found');}
try{
 $identity=PlatformAuth::requireSession($_SESSION);
 $db=Db::connect();
 $q=$db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=?');
 $q->execute([$identity['id']]);$admin=$q->fetch(PDO::FETCH_ASSOC);
 if(!$admin||!(bool)$admin['enabled']||$admin['role']!==$identity['role']){http_response_code(403);exit('Access denied');}
 if(!in_array($identity['role'],$access[$view],true)){http_response_code(403);exit('Access denied');}
 $filter=new \AIVisiory\Platform\ArchivePage($_GET);
 $operator=$identity['role']==='operator'?(int)$identity['id']:null;
 $revision=$operator===null?null:OperatorProjects::version($db,$operator);
 $lang=match($_GET['lang']??'ru'){'uk','ua'=>'uk','en'=>'en',default=>'ru'};
 $labels=OperatorProjectView::labels($lang);
 $fragment=OperationsGrid::fragment($_GET);
 if($fragment&&$write)throw new InvalidArgumentException('INVALID_REQUEST');
 $accessGrid=in_array($fragment,['assigned','changes'],true);
 if($accessGrid&&(!isset($_GET['access_project'])||$view!=='projects'||$identity['role']!=='owner')){
  http_response_code(403);exit('Access denied');
 }
 // Do not append data from a new session or a changed set of assignments to an older table.
 $_SESSION['operations_grid']??=bin2hex(random_bytes(12));
 $context=$_SESSION['operations_grid'].'.'.($revision??'');
 if($fragment&&isset($_GET['ops_context'])&&$_GET['ops_context']!==$context){http_response_code(409);exit;}
 $base=['lang'=>$lang,'ops_context'=>$context];
 $panel='';
 if(isset($_GET['access_project'])||$write){
  if($view!=='projects'||$identity['role']!=='owner'){http_response_code(403);exit('Access denied');}
  $pid=filter_var($_GET['access_project']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if(!$pid)throw new InvalidArgumentException('INVALID_PROJECT');
  if($write){
   try{
    Security::requireCsrf($_POST['csrf']??null);
    if(($_POST['confirm']??null)!=='yes'||!is_string($_POST['operator_email']??null)||!is_string($_POST['revision']??null)||!is_string($_POST['assignment']))
     throw new InvalidArgumentException('INVALID_ASSIGNMENT');
    OperatorProjects::change($db,$identity['id'],$pid,$_POST['operator_email'],$_POST['assignment'],$_POST['revision']);
   }catch(InvalidArgumentException $e){http_response_code(422);exit($labels[6]);}
   catch(RuntimeException $e){
    $status=match($e->getMessage()){'FORBIDDEN','CSRF_INVALID'=>403,'STALE_ASSIGNMENT'=>409,default=>503};
    http_response_code($status);exit($labels[6]);
   }
   $_SESSION['access_updated']=$pid;
   header('Location: ?lang='.$lang.'&access_project='.$pid.'#operator-access',true,303);exit;
  }
  if(!$fragment&&($_SESSION['access_updated']??null)===$pid){
   unset($_SESSION['access_updated']);$panel='<p role="status">'.$labels[7].'</p>';
  }
  $base['access_project']=$pid;
  if(!$fragment||$accessGrid){
   $panel.=OperatorProjectView::panel($db,$pid,$lang,Security::csrfToken(),$_GET,$base);
   if($accessGrid){echo $panel;exit;}
  }
 }elseif($operator!==null)$panel='<p>'.$labels[9].'</p>';
 if($fragment)session_write_close();
 // Previously issued seek links can contain a cursor, longer searches or larger page numbers.
 $legacy=!$fragment&&(isset($_GET['next'])||isset($_GET['prev'])||mb_strlen($filter->q)>100||$filter->page>100000);
 $sections=$legacy?OperationsReadModel::load($db,$view,$filter,$operator):
  OperationsReadModel::live($db,$view,$_GET,$operator,$lang);
}catch(InvalidArgumentException $e){
 http_response_code(400);exit('Invalid filter');
}catch(Throwable $e){
 if($e instanceof RuntimeException && $e->getMessage()==='STALE_ASSIGNMENT'){http_response_code(409);exit;}
 if($e instanceof RuntimeException && $e->getMessage()==='PLATFORM_UNAUTHENTICATED'){http_response_code(401);exit('Authentication required');}
 error_log('Platform operations view unavailable: '.get_class($e));
 http_response_code(503);exit('Operations data temporarily unavailable');
}

$locale=($_GET['lang']??'ru');if($locale==='ua')$locale='uk';if(!in_array($locale,['en','ru','uk'],true))$locale='ru';
$text=[
 'en'=>[
  'title'=>['users'=>'Users','projects'=>'Projects','services'=>'Service runs','costs'=>'Provider usage and price drafts','billing'=>'Wallet and top-ups','jobs'=>'Job queues','security'=>'Security activity','audit'=>'Audit events','reports'=>'SEO reports'],
  'subtitle'=>'Read-only operational data. This page does not change customer records or activate integrations.',
  'empty'=>'No records are available for this section.','back'=>'Platform administration','updated'=>'Latest activity',
  'section_names'=>['users'=>'Recent users','projects'=>'Recent projects','service_runs'=>'Service runs by status','provider_usage'=>'Provider usage, last 30 days','price_drafts'=>'Unpublished price drafts','wallets'=>'Wallet balances','topups'=>'Top-up summary','seo_jobs'=>'SEO queue','offline_jobs'=>'Offline queue','login_activity'=>'Customer sign-in events','login_attempts'=>'Login attempt counts','platform_admins'=>'Platform administrator events','audit_events'=>'Recent audit events','page_checks'=>'Saved SEO reports by day'],
  'headers'=>['users'=>'User ID','email'=>'Email','created_at'=>'Created','tenant_count'=>'Active tenants','project_id'=>'Project ID','tenant'=>'Tenant','hostname'=>'Hostname','url_count'=>'URLs','service_id'=>'Service','state'=>'State','run_count'=>'Runs','issue_count'=>'Issues','last_run'=>'Last run','provider'=>'Provider','unit'=>'Unit','units_30d'=>'Units, 30 days','last_reported_day'=>'Last reported day','cost_micro_usd'=>'Cost, micro USD','price_micro_usd'=>'Price, micro USD','target_margin_bps'=>'Target margin, bps','revision'=>'Revision','updated_at'=>'Updated','wallet_id'=>'Wallet ID','user_id'=>'User ID','currency'=>'Currency','available_cents'=>'Available cents','reserved_cents'=>'Reserved cents','operation_count'=>'Operations','charged_cents'=>'Charged cents','refunded_cents'=>'Wallet credits from refunds, cents','net_charged_cents'=>'Net charged, cents','topup_count'=>'Top-ups','amount_cents'=>'Amount, cents','last_created'=>'Last created','job_type'=>'Queue','status'=>'Status','last_updated'=>'Last updated','activity_day'=>'Day','method'=>'Method','event_type'=>'Event type','event_count'=>'Events','outcome'=>'Outcome','attempt_count'=>'Attempts','admin_id'=>'Admin ID','event'=>'Event','area'=>'Area','actor_id'=>'Actor ID','occurred_at'=>'Occurred','report_day'=>'Day','report_count'=>'Reports','passed_count'=>'Passed','last_check'=>'Last check'],
 ],
 'ru'=>[
  'title'=>['users'=>'Пользователи','projects'=>'Проекты','services'=>'Запуски сервисов','costs'=>'Расходы провайдеров и черновики цен','billing'=>'Кошельки и пополнения','jobs'=>'Очереди заданий','security'=>'События безопасности','audit'=>'Аудит действий','reports'=>'SEO-отчёты'],
  'subtitle'=>'Данные доступны только для просмотра. Страница не меняет клиентские записи и не включает интеграции.',
  'empty'=>'В этом разделе пока нет записей.','back'=>'Администрирование платформы','updated'=>'Последняя активность',
  'section_names'=>['users'=>'Последние пользователи','projects'=>'Последние проекты','service_runs'=>'Запуски сервисов по статусу','provider_usage'=>'Использование провайдеров за 30 дней','price_drafts'=>'Неопубликованные черновики цен','wallets'=>'Баланс кошельков','topups'=>'Сводка пополнений','seo_jobs'=>'Очередь SEO-заданий','offline_jobs'=>'Очередь автономных заданий','login_activity'=>'Входы пользователей','login_attempts'=>'Количество попыток входа','platform_admins'=>'Действия администраторов платформы','audit_events'=>'Последние события аудита','page_checks'=>'Сохранённые SEO-отчёты по дням'],
  'headers'=>['users'=>'ID пользователя','email'=>'Электронная почта','created_at'=>'Создан','tenant_count'=>'Активные аккаунты','project_id'=>'ID проекта','tenant'=>'Аккаунт','hostname'=>'Домен','url_count'=>'URL','service_id'=>'Сервис','state'=>'Состояние','run_count'=>'Запуски','issue_count'=>'Проблемы','last_run'=>'Последний запуск','provider'=>'Провайдер','unit'=>'Единица','units_30d'=>'Единиц за 30 дней','last_reported_day'=>'Последний отчёт','cost_micro_usd'=>'Себестоимость, микро USD','price_micro_usd'=>'Цена, микро USD','target_margin_bps'=>'Целевая маржа, б.п.','revision'=>'Версия','updated_at'=>'Изменён','wallet_id'=>'ID кошелька','user_id'=>'ID пользователя','currency'=>'Валюта','available_cents'=>'Доступно, центов','reserved_cents'=>'Резерв, центов','operation_count'=>'Операции','charged_cents'=>'Списано, центов','refunded_cents'=>'Возвращено на баланс, центов','net_charged_cents'=>'Списано после возвратов, центов','topup_count'=>'Пополнения','amount_cents'=>'Сумма, центов','last_created'=>'Последнее создание','job_type'=>'Очередь','status'=>'Статус','last_updated'=>'Обновлено','activity_day'=>'День','method'=>'Способ','event_type'=>'Тип события','event_count'=>'События','outcome'=>'Результат','attempt_count'=>'Попытки','admin_id'=>'ID администратора','event'=>'Событие','area'=>'Раздел','actor_id'=>'ID участника','occurred_at'=>'Время','report_day'=>'День','report_count'=>'Отчёты','passed_count'=>'Успешно','last_check'=>'Последняя проверка'],
 ],
 'uk'=>[
  'title'=>['users'=>'Користувачі','projects'=>'Проєкти','services'=>'Запуски сервісів','costs'=>'Витрати провайдерів і чернетки цін','billing'=>'Гаманці та поповнення','jobs'=>'Черги завдань','security'=>'Події безпеки','audit'=>'Аудит дій','reports'=>'SEO-звіти'],
  'subtitle'=>'Дані доступні лише для перегляду. Сторінка не змінює клієнтські записи та не вмикає інтеграції.',
  'empty'=>'У цьому розділі поки немає записів.','back'=>'Адміністрування платформи','updated'=>'Остання активність',
  'section_names'=>['users'=>'Останні користувачі','projects'=>'Останні проєкти','service_runs'=>'Запуски сервісів за статусом','provider_usage'=>'Використання провайдерів за 30 днів','price_drafts'=>'Неопубліковані чернетки цін','wallets'=>'Баланс гаманців','topups'=>'Зведення поповнень','seo_jobs'=>'Черга SEO-завдань','offline_jobs'=>'Черга автономних завдань','login_activity'=>'Входи користувачів','login_attempts'=>'Кількість спроб входу','platform_admins'=>'Дії адміністраторів платформи','audit_events'=>'Останні події аудиту','page_checks'=>'Збережені SEO-звіти за днями'],
  'headers'=>['users'=>'ID користувача','email'=>'Електронна пошта','created_at'=>'Створено','tenant_count'=>'Активні облікові записи','project_id'=>'ID проєкту','tenant'=>'Обліковий запис','hostname'=>'Домен','url_count'=>'URL','service_id'=>'Сервіс','state'=>'Стан','run_count'=>'Запуски','issue_count'=>'Проблеми','last_run'=>'Останній запуск','provider'=>'Провайдер','unit'=>'Одиниця','units_30d'=>'Одиниць за 30 днів','last_reported_day'=>'Останній звіт','cost_micro_usd'=>'Собівартість, мікро USD','price_micro_usd'=>'Ціна, мікро USD','target_margin_bps'=>'Цільова маржа, б.п.','revision'=>'Версія','updated_at'=>'Змінено','wallet_id'=>'ID гаманця','user_id'=>'ID користувача','currency'=>'Валюта','available_cents'=>'Доступно, центів','reserved_cents'=>'Резерв, центів','operation_count'=>'Операції','charged_cents'=>'Списано, центів','refunded_cents'=>'Повернено на баланс, центів','net_charged_cents'=>'Списано після повернень, центів','topup_count'=>'Поповнення','amount_cents'=>'Сума, центів','last_created'=>'Останнє створення','job_type'=>'Черга','status'=>'Статус','last_updated'=>'Оновлено','activity_day'=>'День','method'=>'Спосіб','event_type'=>'Тип події','event_count'=>'Події','outcome'=>'Результат','attempt_count'=>'Спроби','admin_id'=>'ID адміністратора','event'=>'Подія','area'=>'Розділ','actor_id'=>'ID учасника','occurred_at'=>'Час','report_day'=>'День','report_count'=>'Звіти','passed_count'=>'Успішно','last_check'=>'Остання перевірка'],
 ],
];
$t=$text[$locale];$title=$t['title'][$view];
if($view==='projects'&&$identity['role']==='owner')$t['subtitle']=match($locale){
 'ru'=>'Откройте доступ операторов у нужного проекта, чтобы назначить или отозвать право просмотра.',
 'uk'=>'Відкрийте доступ операторів у потрібному проєкті, щоб надати або відкликати право перегляду.',
 default=>'Open operator access for a project to grant or revoke viewing rights.'
};
$selectedAccess=isset($pid)?'&amp;access_project='.(int)$pid.'#operator-access':'';
$e=static fn(mixed $value):string=>htmlspecialchars((string)($value??'—'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$outcomes=OperationsGrid::outcomes($locale);
$t['headers']['job_count']=match($locale){'ru'=>'Задания','uk'=>'Завдання',default=>'Jobs'};
$hint=match($locale){'ru'=>'Поиск по всем столбцам','uk'=>'Пошук у всіх стовпцях',default=>'Search all columns'};
$lists='';
foreach($sections as $section){
 $heading=$t['section_names'][$section['key']];
 $columns=[];
 foreach($section['columns'] as $column)$columns[$column]=$t['headers'][$column]??$column;
 $rows='';
 foreach($section['rows'] as $row){
  $rows.='<tr>';
  foreach($columns as $column=>$label){
   $value=$row[$column]??null;
   if($column==='outcome')$value=$outcomes[$value]??$value;
   $rows.='<td>'.$e($value);
   if($column==='project_id'&&$view==='projects'&&$identity['role']==='owner')
    $rows.=' <a href="?lang='.$e($locale).'&amp;access_project='.(int)$row['project_id'].'#operator-access">'.$e($labels[0]).'</a>';
   $rows.='</td>';
  }
  $rows.='</tr>';
 }
 if($legacy){
  $table=$rows?'<div class="table-scroll"><table><thead><tr><th scope="col">'.implode('</th><th scope="col">',array_map($e,$columns)).
   '</th></tr></thead><tbody>'.$rows.'</tbody></table></div>':'<p>'.$e($t['empty']).'</p>';
 }else{
  $table=$section['grid']->liveTable($base,$section['total'],$heading,$columns,$rows,$t['empty'],$hint);
  if($fragment){echo $table;exit;}
 }
 $lists.='<section class="panel"><h2>'.$e($heading).'</h2>'.$table.'</section>';
}
$crumbs=Breadcrumbs::render([Breadcrumbs::home(),['label'=>$t['back'],'url'=>'/aivisiory/admin?lang='.$locale],['label'=>$title]]);
?><!doctype html>
<html lang="<?=$e($locale)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>AIVisiory — <?=$e($title)?></title>
<link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css">
<link rel="stylesheet" href="/aivisiory/assets/css/page-platform-admin-index.css">
<link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg">
<link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css">
<?=PlatformAuth::tabScript($revision)?></head>
<body><main class="shell"><?=$crumbs?>
<p class="locale-switch"><a href="?lang=en<?=$selectedAccess?>" lang="en">EN</a> · <a href="?lang=ru<?=$selectedAccess?>" lang="ru">RU</a> · <a href="?lang=uk<?=$selectedAccess?>" lang="uk">UA</a></p>
<h1><?=$e($title)?></h1><p><?=$e($t['subtitle'])?></p>
<nav class="admin-ops-nav" aria-label="<?=$e($t['back'])?>">
<?php foreach($t['title'] as $route=>$label):if(!in_array($identity['role'],$access[$route],true))continue;?>
<a href="/aivisiory/admin/<?=$e($route)?>?lang=<?=$e($locale)?>"><?=$e($label)?></a> ·
<?php endforeach;?></nav>
<?=$panel?><?=$legacy?$filter->controls($locale):''?><?=$lists?>
<?php if($view==='jobs'&&in_array($identity['role'],['owner','operator'],true)):?>
<p><a href="/aivisiory/admin/groq-review?lang=<?=$e($locale)?>"><?=$e(match($locale){'ru'=>'Разбор неопределённых заданий Groq','uk'=>'Розгляд невизначених завдань Groq',default=>'Review uncertain Groq jobs'})?></a></p>
<?php endif;?>
<p><a href="/aivisiory/admin?lang=<?=$e($locale)?>"><?=$e($t['back'])?></a></p></main></body></html>
