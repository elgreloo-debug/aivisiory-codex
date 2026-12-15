<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Google/GoogleConnections.php';

use AIVisiory\Navigation\Breadcrumbs;
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Google\GoogleConnections;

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
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$message = '';
try {
    SessionGuard::touch();
    $identity = Security::requireIdentity($_SESSION);
    $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $project = filter_var($requestMethod === 'POST' ? ($_POST['project_id'] ?? null) : ($_GET['project_id'] ?? null), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$project) throw new RuntimeException('FORBIDDEN');
    $db = Db::connect();
    if (!Security::projectAccess($db, $identity['tenant_id'], $identity['user_id'], $project)) throw new RuntimeException('FORBIDDEN');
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
        if ($action === 'bind') {
            $message = $t['paused'];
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
<p><a href="/aivisiory/dashboard?lang=<?=$e($lang)?>">← <?=$e($t['dashboard'])?></a></p><h1><?=$e($t['title'])?></h1><p><?=$e($t['intro'])?></p><p class="notice" role="status"><?=$e($t['paused'])?></p><p><?=$e($t['access'])?></p>
<?php if ($message !== ''): ?><p role="status"><?=$e($message)?></p><?php endif; ?>
<?php foreach ($bindings as $binding): ?><p><strong><?=$e($binding['resource_type'])?></strong>: <?=$e($binding['display_name'])?></p><?php endforeach; ?>
<?php if (!$connections): ?><p><?=$e($t['empty'])?></p><?php else: foreach ($connections as $connection): ?><section class="panel"><h2><?=$e($t['connection'])?>: <?=$e($connection['google_email'])?></h2><form method="post" onsubmit="return confirm(<?=json_encode($t['confirm'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)?>)"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="lang" value="<?=$e($lang)?>"><input type="hidden" name="project_id" value="<?=$project?>"><input type="hidden" name="connection_id" value="<?=$e($connection['id'])?>"><button type="submit" name="action" value="disconnect"><?=$e($t['disconnect'])?></button></form></section><?php endforeach; endif; ?>
</main></body></html>
