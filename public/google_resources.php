<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Google/GoogleAnalyticsService.php';
use AIVisiory\Google\GoogleAnalyticsService;
require_once __DIR__."/../src/Google/GoogleOAuth.php";
require_once __DIR__."/../src/Google/ResourceChoice.php";
use AIVisiory\Google\ResourceChoice;

use AIVisiory\Navigation\Breadcrumbs;
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Google\GoogleConnections;
use AIVisiory\Dashboard\ProjectRepository;

Security::headers();
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (session_status() !== PHP_SESSION_ACTIVE) session_start(Security::sessionOptions($secure));
$copy = [
    'en'=>['home'=>'Home','dashboard'=>'Dashboard','title'=>'Google Search Console and Analytics','intro'=>'External Google access is paused until separately approved. No OAuth or API request is sent from this page.','paused'=>'Google data synchronization is unavailable. You can review existing local bindings or remove a saved connection.','empty'=>'No Google accounts are connected.','connection'=>'Google account','disconnect'=>'Remove saved Google connection','confirm'=>'Remove this saved connection from AIVisiory?','language'=>'Language','access'=>'Search Console and Analytics access is read-only when enabled.'],
    'ru'=>['home'=>'Главная','dashboard'=>'Личный кабинет','title'=>'Google Search Console и Analytics','intro'=>'Внешнее подключение Google приостановлено до отдельного согласования. Эта страница не отправляет OAuth- или API-запросы.','paused'=>'Синхронизация данных Google недоступна. Можно посмотреть сохранённые локальные привязки или удалить сохранённое подключение.','empty'=>'Подключённых аккаунтов Google нет.','connection'=>'Аккаунт Google','disconnect'=>'Удалить сохранённое подключение','confirm'=>'Удалить сохранённое подключение из AIVisiory?','language'=>'Язык','access'=>'При включении доступ к Search Console и Analytics будет только для чтения.'],
    'uk'=>['home'=>'Головна','dashboard'=>'Кабінет','title'=>'Google Search Console та Analytics','intro'=>'Зовнішнє підключення Google призупинено до окремого погодження. Ця сторінка не надсилає OAuth- або API-запитів.','paused'=>'Синхронізація даних Google недоступна. Можна переглянути збережені локальні прив’язки або видалити збережене підключення.','empty'=>'Підключених облікових записів Google немає.','connection'=>'Обліковий запис Google','disconnect'=>'Видалити збережене підключення','confirm'=>'Видалити збережене підключення з AIVisiory?','language'=>'Мова','access'=>'Після ввімкнення доступ до Search Console та Analytics буде лише для читання.'],
];
$lang = $_GET['lang'] ?? $_SESSION['locale'] ?? 'en';
if ($lang === 'ua') $lang = 'uk';
if (!is_string($lang) || !isset($copy[$lang])) $lang = 'en';
$t = $copy[$lang];
$enabled = false;
try {
    \AIVisiory\Google\LocalGoogleRead::assertEnabled();
    $enabled = true;
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'EXTERNAL_INTEGRATION_NOT_APPROVED') throw $error;
}
[$connect,$choose,$attach,$noResources,$failed] = match ($lang) {
    'ru'=>['Подключить','Выбрать ресурс','Привязать к проекту','Доступных ресурсов нет.','Не удалось получить или привязать ресурс. Проверьте права и повторите попытку.'],
    'uk'=>['Підключити','Вибрати ресурс','Прив’язати до проєкту','Немає доступних ресурсів.','Не вдалося отримати або прив’язати ресурс. Перевірте права та повторіть спробу.'],
    default=>['Connect','Choose resource','Link to project','No accessible resources.','Could not load or link the resource. Check access and try again.'],
};
require_once __DIR__.'/../src/Google/GoogleMetrics.php';
[$explain,$skip,$continue,$refresh,$pages,$emptyPages,$columns,$retry]=match($lang){
 'ru'=>['Выберите аккаунт Google и разрешите AIVisiory читать данные. Затем выберите сайт Search Console и ресурс GA4 для этого проекта.','Пропустить и перейти к анализу','Перейти к анализу','Обновить данные страниц','До 25 страниц за 28 дней','За этот период данных для домена нет.',['Страница','Клики','Показы','Просмотры','Активные пользователи'],'Не удалось загрузить данные страниц. Повторите запрос.'],
 'uk'=>['Виберіть обліковий запис Google і дозвольте AIVisiory читати дані. Потім виберіть сайт Search Console та ресурс GA4 для цього проєкту.','Пропустити й перейти до аналізу','Перейти до аналізу','Оновити дані сторінок','До 25 сторінок за 28 днів','За цей період даних для домену немає.',['Сторінка','Кліки','Покази','Перегляди','Активні користувачі'],'Не вдалося завантажити дані сторінок. Повторіть запит.'],
 default=>['Choose a Google account and grant AIVisiory read-only access. Then select a Search Console site and GA4 property for this project.','Skip and continue to analysis','Continue to analysis','Refresh page data','Up to 25 pages over 28 days','No data for this domain in this period.',['Page','Clicks','Impressions','Views','Active users'],'Could not load page data. Try again.'],
};

require_once __DIR__.'/../src/Google/GoogleOAuthService.php';
require_once __DIR__.'/../src/Google/GooglePropertiesService.php';
require_once __DIR__.'/../src/Google/fetch-sample-data.php';
$pair=null;
$pairId=null;
$isSample=false;
[$savePair,$revoke,$warning,$shared,$reconnect,$week,$queryColumns,$gaColumns,$saved]=match($lang){
 'ru'=>['Сохранить выбор','Отключить аккаунт и отозвать доступ в Google','Google может отозвать все разрешения приложения для этого аккаунта. Удалить подключение и выбор ресурсов?','Аккаунт используется в другом подключении. Доступ в Google сохранён. Можно удалить локальную привязку.','Проверьте права и подключите аккаунт заново.','Отчёт за 7 дней',['Запрос','Клики','Показы','CTR, %','Позиция'],['Страница','Сеансы','Активные пользователи'],'Выбор сохранён.'],
 'uk'=>['Зберегти вибір','Відключити акаунт і відкликати доступ у Google','Google може відкликати всі дозволи застосунку для цього акаунта. Видалити підключення та вибір ресурсів?','Акаунт має інші підключення. Доступ у Google збережено. Можна видалити локальний зв’язок.','Перевірте права й підключіть акаунт знову.','Звіт за 7 днів',['Запит','Кліки','Покази','CTR, %','Позиція'],['Сторінка','Сеанси','Активні користувачі'],'Вибір збережено.'],
 default=>['Save selection','Disconnect account and revoke Google access','Google may revoke all app permissions for this account. Remove the connection and selected resources?','This account has another connection. Google access remains active. You can unlink locally.','Check permissions and reconnect.','7-day report',['Query','Clicks','Impressions','CTR, %','Position'],['Page','Sessions','Active users'],'Selection saved.'],
};
$pageReport = null;
$readingPages=false;
$selection = null;
$services = ['GSC'=>'Google Search Console','GA4'=>'Google Analytics 4'];
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$message = '';
try {
    SessionGuard::touch();
    $identity = Security::requireIdentity($_SESSION);
    $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if(($_GET['new_project']??'')==='1'){
        if(!$enabled){http_response_code(503);exit($e($t['paused']));}
        require __DIR__.'/../src/Google/new_project.php';
        exit;
    }
    $project = filter_var($requestMethod === 'POST' ? ($_POST['project_id'] ?? null) : ($_GET['project_id'] ?? null), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$project) throw new RuntimeException('FORBIDDEN');
    $db = Db::connect();
    if (!Security::projectAccess($db, $identity['tenant_id'], $identity['user_id'], $project)) throw new RuntimeException('FORBIDDEN');
    $activeProject = ProjectRepository::activeProject($db, $identity['tenant_id'], $identity['user_id'], $project);
    $archived = !$activeProject;
    $enabled = $enabled && !$archived;
    if ($enabled) header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self' https://accounts.google.com");
    $archiveNotice = match($lang) {
        'ru'=>'Проект в архиве. Чтобы подключить или выбрать ресурс Google, восстановите проект. Отключение доступно.',
        'uk'=>'Проєкт в архіві. Щоб підключити або вибрати ресурс Google, відновіть проєкт. Відключення доступне.',
        default=>'This project is archived. Restore it to connect or choose a Google resource. You can still disconnect.',
    };
    // Only a successful callback can request one list automatically. Never bind on GET.
    if ($enabled && $requestMethod==='GET' && is_string($_GET['discover']??null)) {
        foreach (['BOTH'=>'Google']+$services as $source=>$name) {
            $request=$_SESSION['google_discovery'][$source]??null;
            if (!$request || $request['expires']<=time() || !hash_equals($request['key'],$_GET['discover'])
                || $request['project']!==$project || $request['tenant']!==$identity['tenant_id']
                || $request['user']!==$identity['user_id']) continue;
            unset($_SESSION['google_discovery'][$source]);
            $connection=$request['connection'];
            $scope=[$identity['tenant_id'],$identity['user_id'],$project,$connection];
            try {
                if($source==='BOTH'){
                    $pairId=$connection;
                    $pair=(new \AIVisiory\Google\GooglePropertiesService($db,$identity['tenant_id'],$project,$connection))->choices($_SESSION,$identity['user_id'],$activeProject['hostname']);
                    break;
                }
                $resources=(new GoogleAnalyticsService($db,...$scope))->resources($source);
                $selection=[$connection,$source,$resources,ResourceChoice::issue($_SESSION,[...$scope,$source],$resources,time())];
            } catch (Throwable $failure) {
                $message=\AIVisiory\Google\GoogleReadFailure::guidance($failure->getMessage(),$lang,$readingPages?$retry:$failed);
            }
            break;
        }
    }
    if ($requestMethod === 'POST') {
        Security::requireCsrf($_POST['csrf'] ?? null);
        $connection = filter_var($_POST['connection_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$connection) throw new RuntimeException('FORBIDDEN');
        $action = $_POST['action'] ?? '';
        if ($action === 'disconnect') {
            GoogleConnections::disconnect($db, $identity['tenant_id'], $identity['user_id'], $project, $connection);
            header('Location: /aivisiory/google-resources?project_id='.$project.'&lang='.$lang, true, 303);
            exit;
        }
        if($enabled && in_array($action,['choose_pair','save_pair','revoke'],true)){
            $tenant=$identity['tenant_id'];
            $user=$identity['user_id'];
            try {
                if($action==='revoke'){
                    if(($_POST['confirm_revoke']??'')!=='yes')throw new RuntimeException('FORBIDDEN');
                    (new \AIVisiory\Google\GoogleOAuthService($db,$tenant,$project,$connection))->disconnect($user);
                    header('Location: /aivisiory/google-resources?project_id='.$project.'&lang='.$lang,true,303);
                    exit;
                }
                if($action==='choose_pair'){
                    $pairId=$connection;
                    $pair=(new \AIVisiory\Google\GooglePropertiesService($db,$tenant,$project,$connection))->choices($_SESSION,$user,$activeProject['hostname']);
                }else{
                    $ids=$_POST['resources']??[];
                    foreach(['GSC','GA4'] as $type){
                        if(!is_string($ids[$type]??null))throw new RuntimeException('INVALID_RESOURCE');
                        ResourceChoice::consume($_SESSION,[$tenant,$user,$project,$connection,$type],$_POST['choices'][$type]??null,$ids[$type],time());
                    }
                    GoogleConnections::bindPair($db,$tenant,$user,$project,$connection,$ids);
                    $message=$saved;
                }
            }catch(Throwable $failure){
                $message=$failure->getMessage()==='GOOGLE_SHARED_GRANT'?$shared:\AIVisiory\Google\GoogleReadFailure::guidance($failure->getMessage(),$lang,$failed);
            }
        } elseif (in_array($action,['choose','bind','pages','sample'],true)) {
            $source=$_POST['source']??'';
            if (!is_string($source) || !isset($services[$source])) throw new InvalidArgumentException('INVALID_RESOURCE_TYPE');
            if (!$enabled) {
                $message=$archived?'':$t['paused'];
            } else {
                $args=[$db,$identity['tenant_id'],$identity['user_id'],$project,$connection];
                $scope=[$identity["tenant_id"],$identity["user_id"],$project,$connection,$source];
                try {
                    if ($action==='sample') {
                        $isSample=true;
                        $pageReport=\AIVisiory\Google\fetchSampleData($db,$identity['tenant_id'],$identity['user_id'],$project,$source);
                    } elseif ($action==='choose') {
                        $resources=(new GoogleAnalyticsService(...$args))->resources($source);
                        $selection=[$connection,$source,$resources,ResourceChoice::issue($_SESSION,$scope,$resources,time())];
                    } else {
                        $resource=$_POST['resource']??null;
                        if (!is_string($resource)) throw new InvalidArgumentException('INVALID_RESOURCE');
                        if($action==='bind'){
                            ResourceChoice::consume($_SESSION,$scope,$_POST["choice"]??null,$resource,time());
                            GoogleConnections::bind(...[...$args,$source,$resource]);
                        }
                        $readingPages=true;
                        $pageReport=\AIVisiory\Google\GoogleMetrics::projectPages(...[...$args,$source,$resource]);
                    }
                } catch (Throwable $failure) {
                    http_response_code(\AIVisiory\Google\GoogleReadFailure::status($failure->getMessage()));
                    $message=\AIVisiory\Google\GoogleReadFailure::guidance($failure->getMessage(),$lang,$readingPages?$retry:$failed);
                }
            }
        } else {
            http_response_code(400);
            throw new InvalidArgumentException('INVALID_ACTION');
        }
    } elseif ($requestMethod !== 'GET') {
        http_response_code(405);
        header('Allow: GET, POST');
        exit;
    }
    $connections = GoogleConnections::list($db, $identity['tenant_id'], $identity['user_id'], $project);
    $bindings = GoogleConnections::bindings($db, $identity['tenant_id'], $identity['user_id'], $project);
    $csrf = Security::csrfToken();
} catch (Throwable $e) {
    error_log('Google resources local view unavailable: '.get_class($e));
    http_response_code(403);
    exit($lang === 'en' ? 'Access denied or project unavailable' : ($lang === 'uk' ? 'Немає доступу до проєкту' : 'Нет доступа к проекту'));
}
$crumbs = Breadcrumbs::render([Breadcrumbs::home($lang),['label'=>$t['dashboard'],'url'=>'/aivisiory/dashboard?lang='.$lang],['label'=>$t['title']]], $lang);
?><!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>AIVisiory — <?=$e($t['title'])?></title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head><body><main class="shell">
<?=$crumbs?><nav class="locale-switch" aria-label="<?=$e($t['language'])?>"><a href="?project_id=<?=$project?>&lang=en" lang="en">EN</a> · <a href="?project_id=<?=$project?>&lang=ru" lang="ru">RU</a> · <a href="?project_id=<?=$project?>&lang=uk" lang="uk">UA</a></nav>
<p><a href="/aivisiory/dashboard?lang=<?=$e($lang)?>">← <?=$e($t['dashboard'])?></a></p>
<h1><?=$e($t['title'])?></h1>
<?php if ($activeProject): ?><p><strong><?=$e($activeProject['hostname'])?></strong></p><?php endif; ?>
<?php if ($archived): ?>
<p class="notice" role="status"><?=$e($archiveNotice)?></p>
<?php elseif (!$enabled): ?>
<p><?=$e($t['intro'])?></p><p class="notice" role="status"><?=$e($t['paused'])?></p>
<?php endif; ?>
<?php if(!$pair): ?>
<?php if($activeProject): ?>
<?php if($enabled): ?><p><?=$e($explain)?></p><?php endif; ?>
<p><a id="continue-analysis" href="/aivisiory/analysis-workspace?project_id=<?=$project?>&amp;lang=<?=$e($lang)?>"><?=$e($bindings?$continue:$skip)?></a></p>
<?php endif; ?>
<form method="post" action="/aivisiory/google-connect">
<input type="hidden" name="lang" value="<?=$e($lang)?>">
<input type="hidden" name="project_id" value="<?=$project?>">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<button type="submit" name="source" value="BOTH"<?=$enabled?'':' disabled'?>><?=$e($connect)?> Google (GSC + GA4)</button>
<?php foreach ($services as $source=>$name): ?>
<button type="submit" name="source" value="<?=$source?>"<?=$enabled?'':' disabled'?>><?=$e($connect.' '.$name)?></button>
<?php endforeach; ?>
</form>
<?php endif; ?>
<?php if ($message !== ''): ?><p role="status"><?=$e($message)?></p><?php endif; ?>
<?php foreach ($bindings as $binding): ?><p><strong><?=$e($binding['resource_type'])?></strong>: <?=$e($binding['display_name'])?></p><?php endforeach; ?>
<?php if($pageReport!==null): $offset=$pageReport['source']==='GSC'?1:3; ?>
<section class="panel" id="project-pages">
<h2><?=$e($pageReport['source'].' · '.($isSample?$week:$pages))?></h2>
<p><?=$e($pageReport['start'].' – '.$pageReport['end'])?></p>
<?php if(!$pageReport['rows']): ?><p role="status"><?=$e($emptyPages)?></p><?php else: ?>
<div class="table-wrap"><table><thead><tr><?php foreach(($isSample?($pageReport['source']==='GSC'?$queryColumns:$gaColumns):[$columns[0],$columns[$offset],$columns[$offset+1]]) as $heading): ?><th scope="col"><?=$e($heading)?></th><?php endforeach; ?></tr></thead>
<tbody><?php foreach($pageReport['rows'] as $row): ?><tr><?php foreach($row as $value): ?><td><?=$e($value)?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?></section>
<?php endif; ?>
<?php if (!$connections): ?><p><?=$e($t['empty'])?></p><?php endif; ?>
<?php foreach ($connections as $connection):
    $choosingPair=$pair && $pairId===(int)$connection['id'];
    if($pair && !$choosingPair) continue;
    $kind=$connection['consent_source'];
    $labels=in_array($kind,['LEGACY','BOTH'],true)?$services:[$kind=>$services[$kind]];
?>
<section class="panel"<?=($choosingPair || $selection && $selection[0]===(int)$connection['id'])?' id="resources"':''?>>
<h2><?=$e($t['connection'])?> · <?=$e(implode(' + ',$labels))?> · <?=$e($connection['google_email'])?></h2>
<details><summary><?=$e($t["disconnect"])?></summary><p><?=$e($t["confirm"])?></p>
<form method="post" action="?project_id=<?=$project?>&amp;lang=<?=$e($lang)?>">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<input type="hidden" name="project_id" value="<?=$project?>">
<input type="hidden" name="connection_id" value="<?=$e($connection['id'])?>">
<button type="submit" name="action" value="disconnect"><?=$e($t['disconnect'].' · '.implode(' + ',$labels))?></button>
</form>
</details>
<?php include __DIR__.'/../src/Google/integrations.php'; ?>
<?php if ($enabled && !$choosingPair): foreach ($labels as $source=>$label):
    $selected=$selection && $selection[0]===(int)$connection['id'] && $selection[1]===$source;
?>
<form method="post" action="?project_id=<?=$project?>&amp;lang=<?=$e($lang)?>">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<input type="hidden" name="project_id" value="<?=$project?>">
<input type="hidden" name="connection_id" value="<?=$e($connection['id'])?>">
<input type="hidden" name="source" value="<?=$source?>">
<?php if (!$selected): ?>
<button type="submit" name="action" value="choose"><?=$e($choose.' · '.$label)?></button>
<?php elseif (!$selection[2]): ?><p role="status"><?=$e($noResources." ".$reconnect)?></p>
<?php else: ?>
<?=ResourceChoice::render($selection[2],$source,$lang,$selection[3],$choose." · ".$label,$attach,$activeProject['hostname'])?>
<?php endif; ?>
</form>
<?php foreach($bindings as $linked): if($linked['resource_type']!==$source || (int)$linked['connection_id']!==(int)$connection['id'])continue; ?>
<form method="post">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<input type="hidden" name="project_id" value="<?=$project?>">
<input type="hidden" name="connection_id" value="<?=$e($connection['id'])?>">
<input type="hidden" name="source" value="<?=$e($source)?>">
<input type="hidden" name="resource" value="<?=$e($linked['resource_id'])?>">
<button type="submit" name="action" value="sample"><?=$e($week.' · '.$source)?></button>
<button type="submit" name="action" value="pages"><?=$e($refresh.' · '.$source)?></button>
</form>
<?php endforeach; ?>
<?php endforeach; endif; ?>
</section>
<?php endforeach; ?>
</main></body></html>
