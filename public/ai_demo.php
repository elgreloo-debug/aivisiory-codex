<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {SessionGuard::touch();Security::requireIdentity($_SESSION);}catch(Throwable $e){SessionGuard::pageFailure($e,$_GET['lang']??'ru');}
$csrf=htmlspecialchars(Security::csrfToken(),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — Offline AI Demo</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="stylesheet" href="/aivisiory/assets/css/ai-demo.css"><script src="/aivisiory/assets/js/ai-demo.js" defer></script><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head><body>
<header class="top"><a class="brand" href="/aivisiory/dashboard">AIVisiory<span>.com</span></a><nav><a href="/aivisiory/dashboard" id="demo-dashboard">Dashboard</a><a href="/aivisiory/ai-demo" aria-current="page" id="demo-nav">AI Demo</a></nav></header>
<main class="shell"><div class="intro"><p class="eyebrow" id="demo-mode">Offline preparation · DEMO</p><h1 id="heading">Подготовка AI-анализа</h1><p id="description">Проверьте подготовку запроса без вызова внешнего AI и без списания средств. Вводите только общедоступные или несекретные наблюдения.</p></div>
<div class="demo-layout"><section class="panel"><form id="ai-demo-form" method="post" action="/aivisiory/api/ai/offline-demo" novalidate><input type="hidden" name="csrf" value="<?= $csrf ?>">
<label for="language" id="language-label">Язык ответа</label><select name="language" id="language"><option value="ru">Русский</option><option value="en">English</option><option value="uk">Українська</option></select>
<label for="service_id" id="service-label">Сервис</label><select name="service_id" id="service_id"><option value="ai_page_analysis">AI Page Analysis</option><option value="content">Content</option><option value="keyword_recommendations">Keyword Recommendations</option><option value="content_gaps">Content Gap</option><option value="search_intent">Search Intent</option><option value="geo_readiness">GEO Readiness</option><option value="ai_mentions">AI Mentions</option><option value="ctr_opportunities">CTR Opportunities</option><option value="action_plan">Action Plan</option></select>
<label for="observation" id="observation-label">Наблюдение (до 1500 байт)</label><textarea id="observation" name="observation" maxlength="1500" required rows="5" placeholder="Например: на странице нет понятного описания услуги"></textarea>
<label for="objective" id="objective-label">Цель (до 250 байт)</label><input id="objective" name="objective" maxlength="250" required value="Улучшить качество страницы">
<button id="submit-demo" type="submit">Подготовить без оплаты</button></form></section>
<section class="panel" aria-live="polite" aria-atomic="true"><h2 id="result-heading">Результат подготовки</h2><p id="result-notice" class="footnote">Данные не отправлены AI-провайдеру.</p><dl class="demo-summary" id="demo-summary"></dl><details><summary id="details-label">Сведения о подготовке</summary><pre id="demo-output" class="demo-output"></pre></details></section></div>
<p class="footnote" id="disclaimer">DEMO: не является AI-анализом, не подтверждает внешние SEO-метрики и не создаёт финансовые операции.</p></main></body></html>
