<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
Security::headers();header('Cache-Control: no-store');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 $project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if($project===false||$project===null)throw new InvalidArgumentException('Invalid project');
 $db=Db::connect();$tenant=(int)$identity['tenant_id'];$user=(int)$identity['user_id'];
 if(!Security::projectAccess($db,$tenant,$user,$project))throw new RuntimeException('FORBIDDEN');
 $q=$db->prepare('SELECT c.id AS check_id,c.url_id,c.checked_at,c.issues,c.passed,pu.url FROM seo_page_checks c INNER JOIN project_urls pu ON pu.id=c.url_id AND pu.tenant_id=c.tenant_id AND pu.project_id=c.project_id INNER JOIN tenant_memberships tm ON tm.tenant_id=c.tenant_id AND tm.user_id=:user WHERE c.tenant_id=:tenant AND c.project_id=:project ORDER BY c.id DESC LIMIT 50');
 $q->execute(['user'=>$user,'tenant'=>$tenant,'project'=>$project]);$reports=$q->fetchAll(PDO::FETCH_ASSOC);
 $lang=(string)($_GET['lang']??'en');if(!in_array($lang,['en','ru','uk'],true))$lang='en';
 $labels=['en'=>['title'=>'Recent SEO reports','empty'=>'No saved SEO reports yet.','open'=>'Open action plan','date'=>'Checked','issues'=>'Issues','passed'=>'Passed','back'=>'Dashboard'], 'ru'=>['title'=>'Последние SEO-отчёты','empty'=>'Сохранённых SEO-отчётов пока нет.','open'=>'Открыть план действий','date'=>'Проверен','issues'=>'Проблемы','passed'=>'Пройдено','back'=>'Личный кабинет'], 'uk'=>['title'=>'Останні SEO-звіти','empty'=>'Збережених SEO-звітів поки немає.','open'=>'Відкрити план дій','date'=>'Перевірено','issues'=>'Проблеми','passed'=>'Пройдено','back'=>'Кабінет']][$lang];
 $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 echo '<!doctype html><html lang="'.$e($lang).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — '.$e($labels['title']).'</title><link rel="stylesheet" href="/aivisiory/assets/css/page-seo_reports.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head><body><main><a href="/aivisiory/dashboard">'.$e($labels['back']).'</a><h1>'.$e($labels['title']).'</h1>';
 echo '<p><a href="/aivisiory/analysis-workspace?'.$e(http_build_query(['project_id'=>$project,'lang'=>$lang])).'">'.$e(['en'=>'Local HTML analysis and saved recommendations','ru'=>'Локальный HTML-анализ и сохранённые рекомендации','uk'=>'Локальний HTML-аналіз і збережені рекомендації'][$lang]).'</a></p>';
 if(!$reports)echo '<p>'.$e($labels['empty']).'</p>';
 foreach($reports as $r){$link='/aivisiory/seo-action-workspace?'.http_build_query(['project_id'=>$project,'url_id'=>(int)$r['url_id'],'check_id'=>(int)$r['check_id'],'lang'=>$lang]);echo '<article><strong>'.$e($r['url']).'</strong><p><small>'.$e($labels['date']).': '.$e($r['checked_at']).' · '.$e($labels['issues']).': '.(int)$r['issues'].' · '.$e($labels['passed']).': '.(int)$r['passed'].'</small></p><a href="'.$e($link).'">'.$e($labels['open']).' →</a></article>';}
 echo '</main></body></html>';
}catch(InvalidArgumentException $e){http_response_code(422);echo 'Invalid project';}
catch(Throwable $e){error_log('SEO reports: '.get_class($e));http_response_code(403);echo 'Access denied';}
