<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Platform/PlatformAuth.php';
require_once __DIR__.'/../../src/Platform/ReadinessSnapshot.php';
require_once __DIR__.'/../../src/Navigation/Breadcrumbs.php';

use AIVisiory\Infrastructure\Db;
use AIVisiory\Navigation\Breadcrumbs;
use AIVisiory\Platform\PlatformAuth;
use AIVisiory\Platform\ReadinessSnapshot;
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
try {
    $identity = PlatformAuth::requireSession($_SESSION);
    $db = Db::connect();
    $q = $db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=?');
    $q->execute([$identity['id']]);
    $admin = $q->fetch(PDO::FETCH_ASSOC);
    if (!$admin || !(bool)$admin['enabled'] || $admin['role'] !== $identity['role']) {
        throw new RuntimeException('ACCESS_REVOKED');
    }
    if (!in_array($identity['role'], ['owner', 'operator', 'auditor'], true)) {
        http_response_code(403);
        exit('Access denied');
    }
    $snapshot = ReadinessSnapshot::load(dirname(__DIR__, 2));
} catch (Throwable $e) {
    header('Location: /aivisiory/admin/login', true, 303);
    exit;
}

$lang = (string)($_GET['lang'] ?? 'ru');
if (!in_array($lang, ['en', 'ru', 'uk'], true)) $lang = 'ru';
$copy = [
    'ru' => ['title'=>'Готовность сервисов и факторов','back'=>'Администрирование платформы','intro'=>'Сводка последнего сохранённого аудита. Данные не являются разрешением на запуск.','service_count'=>'Сервисов','certified'=>'E2E сертифицировано','factor_count'=>'SEO-факторов','factor_status'=>'Факторов без полной сертификации','version'=>'Последний аудит','external'=>'Реальные внешние подключения не вызывались.','head'=>['Сервис','Кодовый путь','Класс реализации','Статус приёмки'],'blocked'=>'BLOCKED_E2E_NOT_CERTIFIED','note'=>'Наличие реализации, тестовой фикстуры или общего сценария не подтверждает полный клиентский цикл.','matrix'=>'Основание: release audit и матрицы факторов/сервисов.'],
    'uk' => ['title'=>'Готовність сервісів і факторів','back'=>'Адміністрування платформи','intro'=>'Зведення останнього збереженого аудиту. Дані не є дозволом на запуск.','service_count'=>'Сервісів','certified'=>'E2E сертифіковано','factor_count'=>'SEO-факторів','factor_status'=>'Факторів без повної сертифікації','version'=>'Останній аудит','external'=>'Реальні зовнішні підключення не викликалися.','head'=>['Сервіс','Шлях коду','Клас реалізації','Статус приймання'],'blocked'=>'BLOCKED_E2E_NOT_CERTIFIED','note'=>'Наявність реалізації, тестової фікстури або спільного сценарію не підтверджує повний клієнтський цикл.','matrix'=>'Підстава: release audit і матриці факторів/сервісів.'],
    'en' => ['title'=>'Service and factor readiness','back'=>'Platform administration','intro'=>'Summary from the latest saved audit. This is not launch approval.','service_count'=>'Services','certified'=>'E2E certified','factor_count'=>'SEO factors','factor_status'=>'Factors without full certification','version'=>'Latest audit','external'=>'Real external integrations were not called.','head'=>['Service','Code path','Implementation class','Acceptance status'],'blocked'=>'BLOCKED_E2E_NOT_CERTIFIED','note'=>'An implementation, fixture, or shared scenario does not prove the complete customer lifecycle.','matrix'=>'Source: release audit and factor/service matrices.'],
];
$t = $copy[$lang];
$e = static fn(mixed $v): string => htmlspecialchars((string)($v ?? '—'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$audit = $snapshot['audit'];
$crumbs = Breadcrumbs::render([Breadcrumbs::home(), ['label'=>$t['back'], 'url'=>'/aivisiory/admin?lang='.$lang], ['label'=>$t['title']]]);
?><!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — <?=$e($t['title'])?></title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="stylesheet" href="/aivisiory/assets/css/page-platform-admin-index.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><?=\AIVisiory\Platform\PlatformAuth::tabScript()?></head><body><main class="shell"><?=$crumbs?><p><a href="?lang=en">EN</a> · <a href="?lang=ru">RU</a> · <a href="?lang=uk">UA</a></p><h1><?=$e($t['title'])?></h1><p><?=$e($t['intro'])?></p><section class="panel"><p><?=$e($t['version'])?>: <strong><?=$e($snapshot['version'])?></strong> · <?=$e((string)($audit['date'] ?? ''))?></p><p><strong><?=$e($snapshot['service_total'])?></strong> <?=$e($t['service_count'])?> · <strong><?=$e($snapshot['service_certified'])?></strong> <?=$e($t['certified'])?> · <strong><?=$e($snapshot['factor_total'])?></strong> <?=$e($t['factor_count'])?> · <strong><?=$e($snapshot['factor_blocked'])?></strong> <?=$e($t['factor_status'])?></p><p class="notice"><?=$e($t['external'])?></p><p><?=$e($t['note'])?></p><p><?=$e($t['matrix'])?></p></section><div class="table-scroll"><table><thead><tr><?php foreach($t['head'] as $label):?><th scope="col"><?=$e($label)?></th><?php endforeach;?></tr></thead><tbody><?php foreach($snapshot['services'] as $service):?><tr><th scope="row"><?=$e($service['service_id'] ?? '—')?></th><td><?=$e($service['observed_code_path'] ?? '—')?></td><td><?=$e($service['development_classification'] ?? '—')?></td><td><?=$e($service['acceptance_status'] ?? $t['blocked'])?></td></tr><?php endforeach;?></tbody></table></div><p><a href="/aivisiory/admin?lang=<?=$e($lang)?>"><?=$e($t['back'])?></a></p></main></body></html>
