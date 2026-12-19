<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Platform/PlatformAuth.php';
require_once __DIR__.'/../../src/Platform/AdminLocale.php';
require_once __DIR__.'/../../src/Navigation/Breadcrumbs.php';

use AIVisiory\Infrastructure\Db;
use AIVisiory\Navigation\Breadcrumbs;
use AIVisiory\Platform\AdminLocale;
use AIVisiory\Platform\PlatformAuth;
use AIVisiory\Security\Security;

Security::headers();
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit;
}

session_name('AIVISIORY_PLATFORM');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'));
$lang = AdminLocale::resolve($_GET['lang'] ?? 'ru');
try {
    $identity = PlatformAuth::requireSession($_SESSION);
} catch (Throwable) {
    header('Location: /aivisiory/admin/login?lang=' . rawurlencode($lang), true, 303);
    exit;
}
try {
    $db = Db::connect();
    $q = $db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=?');
    $q->execute([$identity['id']]);
    $admin = $q->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('PayPal status page unavailable: ' . get_class($e));
    http_response_code(503);
    exit('Administration data temporarily unavailable');
}
if (!$admin || !(bool) $admin['enabled'] || $admin['role'] !== $identity['role']) {
    header('Location: /aivisiory/admin/login?lang=' . rawurlencode($lang), true, 303);
    exit;
}
if (!in_array($identity['role'], ['owner', 'auditor'], true)) {
    http_response_code(403);
    exit('Access denied');
}

$text = [
    'en' => [
        'title' => 'PayPal integration status', 'back' => 'Platform administration',
        'state' => 'Not connected', 'body' => 'PayPal is not connected. This page only reports the integration status and does not configure credentials, contact PayPal, or initiate payments.',
        'notice' => 'Real payment processing remains disabled. Integration and sandbox tests require separate approval.',
        'switch' => 'Language',
    ],
    'ru' => [
        'title' => 'Статус интеграции PayPal', 'back' => 'Администрирование платформы',
        'state' => 'Не подключена', 'body' => 'PayPal не подключён. Эта страница только показывает статус: она не настраивает доступы, не обращается к PayPal и не инициирует платежи.',
        'notice' => 'Обработка реальных платежей выключена. Подключение и тесты в sandbox требуют отдельного согласования.',
        'switch' => 'Язык',
    ],
    'uk' => [
        'title' => 'Статус інтеграції PayPal', 'back' => 'Адміністрування платформи',
        'state' => 'Не підключена', 'body' => 'PayPal не підключено. Ця сторінка лише показує статус: вона не налаштовує доступи, не звертається до PayPal і не запускає платежі.',
        'notice' => 'Обробка реальних платежів вимкнена. Підключення та тести в sandbox потребують окремого погодження.',
        'switch' => 'Мова',
    ],
];
$t = $text[$lang];
$e = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$crumbs = Breadcrumbs::render([
    Breadcrumbs::home(),
    ['label' => $t['back'], 'url' => '/aivisiory/admin?lang=' . $lang],
    ['label' => $t['title']],
]);
?><!doctype html>
<html lang="<?= $e($lang) ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>AIVisiory — <?= $e($t['title']) ?></title>
<link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css">
<link rel="stylesheet" href="/aivisiory/assets/css/page-platform-admin-index.css">
<link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><?=\AIVisiory\Platform\PlatformAuth::tabScript()?></head>
<body><main class="shell">
<?= $crumbs ?>
<nav class="locale-switch" aria-label="<?= $e($t['switch']) ?>"><a href="?lang=en" lang="en">EN</a> · <a href="?lang=ru" lang="ru">RU</a> · <a href="?lang=uk" lang="uk">UA</a></nav>
<h1><?= $e($t['title']) ?></h1>
<section class="panel" aria-labelledby="paypal-state"><h2 id="paypal-state"><?= $e($t['state']) ?></h2><p><?= $e($t['body']) ?></p><p class="notice"><?= $e($t['notice']) ?></p></section>
<p><a href="/aivisiory/admin?lang=<?= $e($lang) ?>"><?= $e($t['back']) ?></a></p>
</main></body></html>
