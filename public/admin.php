<?php
declare(strict_types=1);

require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
require_once __DIR__.'/../src/Dashboard/DashboardLocalization.php';
require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';

use AIVisiory\Dashboard\{DashboardLocalization, ProjectRepository};
use AIVisiory\Infrastructure\Db;
use AIVisiory\Navigation\Breadcrumbs;
use AIVisiory\Security\{Security, SessionGuard};

Security::headers();
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off'));

$locale = DashboardLocalization::locale($_GET['lang'] ?? null);
$t = match ($locale) {
    'en' => [
        'dashboard'=>'Dashboard', 'title'=>'Account operations', 'projects'=>'Account projects', 'payments'=>'Payments',
        'payments_status'=>'Operations are disabled pending verification.', 'providers'=>'Providers', 'providers_status'=>'Connection required.',
        'history'=>'Sign-in history', 'demo'=>'Edit demo service prices', 'intro'=>'This page is available to account administrators. Live financial operations and API keys are disabled.',
        'forbidden'=>'Access denied.', 'unavailable'=>'Account operations are temporarily unavailable.',
    ],
    'uk' => [
        'dashboard'=>'Особистий кабінет', 'title'=>'Керування акаунтом', 'projects'=>'Проєкти акаунта', 'payments'=>'Платежі',
        'payments_status'=>'Операції вимкнено до перевірки.', 'providers'=>'Провайдери', 'providers_status'=>'Потрібне підключення.',
        'history'=>'Історія входів', 'demo'=>'Редагувати демонстраційні ціни сервісів', 'intro'=>'Ця сторінка доступна адміністраторам акаунта. Реальні фінансові операції та API-ключі вимкнено.',
        'forbidden'=>'Доступ заборонено.', 'unavailable'=>'Керування акаунтом тимчасово недоступне.',
    ],
    default => [
        'dashboard'=>'Личный кабинет', 'title'=>'Управление аккаунтом', 'projects'=>'Проекты аккаунта', 'payments'=>'Платежи',
        'payments_status'=>'Операции отключены до проверки.', 'providers'=>'Провайдеры', 'providers_status'=>'Требуется подключение.',
        'history'=>'История входов', 'demo'=>'Редактировать демонстрационные цены сервисов', 'intro'=>'Эта страница доступна администраторам аккаунта. Реальные финансовые операции и API-ключи отключены.',
        'forbidden'=>'Доступ запрещён.', 'unavailable'=>'Управление аккаунтом временно недоступно.',
    ],
};
try {
    SessionGuard::touch();
    $identity = Security::requireIdentity($_SESSION);
} catch (Throwable $error) {
    header('Location: /aivisiory/login', true, 303);
    exit;
}
try {
    $db = Db::connect();
    $role = ProjectRepository::membershipRole($db, $identity['tenant_id'], $identity['user_id']);
    if (!in_array($role, ['owner', 'admin'], true)) {
        http_response_code(403);
        exit($t['forbidden']);
    }

    $query = $db->prepare('SELECT COUNT(*) FROM projects WHERE tenant_id=:tenant');
    $query->execute(['tenant'=>$identity['tenant_id']]);
    $count = (int)$query->fetchColumn();
    $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $dashboard = '/aivisiory/dashboard?lang='.$locale;
    $crumbs = Breadcrumbs::render([Breadcrumbs::home($locale), ['label'=>$t['dashboard'], 'url'=>$dashboard], ['label'=>$t['title']]], $locale);
    echo '<!doctype html><html lang="'.$e($locale).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<title>AIVisiory — '.$e($t['title']).'</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head>'
        .'<body><header class="top"><a class="brand" href="'.$e($dashboard).'">AIVisiory.com</a><nav><a href="'.$e($dashboard).'">'.$e($t['dashboard']).'</a></nav></header>'
        .'<main class="shell">'.$crumbs.'<div class="intro"><h1>'.$e($t['title']).'</h1><p>'.$e($t['intro']).'</p></div>'
        .'<div class="summary"><section class="metric"><span>'.$e($t['projects']).'</span><strong>'.$count.'</strong></section>'
        .'<section class="metric"><span>'.$e($t['payments']).'</span><strong>—</strong><small>'.$e($t['payments_status']).'</small></section>'
        .'<section class="metric"><span>'.$e($t['providers']).'</span><strong>—</strong><small>'.$e($t['providers_status']).'</small></section></div>'
        .'<section class="panel"><p><a href="/aivisiory/admin-logins?lang='.$e($locale).'">'.$e($t['history']).'</a></p><p><a href="/aivisiory/demo-prices-admin?lang='.$e($locale).'">'.$e($t['demo']).'</a></p></section></main></body></html>';
} catch (Throwable $error) {
    error_log('Admin failed: '.get_class($error));
    http_response_code(503);
    echo $t['unavailable'];
}
