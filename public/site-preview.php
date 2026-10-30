<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/PublicPage.php';
\AIVisiory\Security\Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
$page=(string)($_GET['page']??'home');$lang=(string)($_GET['lang']??'ru');
try {echo \AIVisiory\PublicSite\PublicPage::render($page,$lang,'/aivisiory');}catch(\Throwable $e){http_response_code(404);echo 'Page unavailable';}
