<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Seo/ReportListText.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;
$lang=\AIVisiory\Seo\ReportListText::locale($_GET['lang']??null);$labels=\AIVisiory\Seo\ReportListText::words($lang);
Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET');exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 SessionGuard::touch();$identity=Security::requireIdentity($_SESSION);
 $project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if($project===false||$project===null)throw new InvalidArgumentException('Invalid project');
 $db=Db::connect();$tenant=(int)$identity['tenant_id'];$user=(int)$identity['user_id'];
 if(!Security::projectAccess($db,$tenant,$user,$project))throw new RuntimeException('FORBIDDEN');
 $q=$db->prepare('SELECT c.id AS check_id,c.url_id,c.checked_at,c.issues,c.passed,pu.url FROM seo_page_checks c INNER JOIN project_urls pu ON pu.id=c.url_id AND pu.tenant_id=c.tenant_id AND pu.project_id=c.project_id INNER JOIN tenant_memberships tm ON tm.tenant_id=c.tenant_id AND tm.user_id=:user AND tm.revoked_at IS NULL INNER JOIN project_memberships pm ON pm.tenant_id=c.tenant_id AND pm.project_id=c.project_id AND pm.user_id=tm.user_id AND pm.revoked_at IS NULL WHERE c.tenant_id=:tenant AND c.project_id=:project ORDER BY c.id DESC LIMIT 50');
 $q->execute(['user'=>$user,'tenant'=>$tenant,'project'=>$project]);$reports=$q->fetchAll(PDO::FETCH_ASSOC);
 $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 echo '<!doctype html><html lang="'.$e($lang).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — '.$e($labels['title']).'</title><link rel="stylesheet" href="/aivisiory/assets/css/page-seo_reports.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head><body><main><a href="/aivisiory/dashboard?project_id='.$project.'&amp;lang='.$e($lang).'">'.$e($labels['back']).'</a><h1>'.$e($labels['title']).'</h1>';
 echo '<p><a href="/aivisiory/analysis-workspace?'.$e(http_build_query(['project_id'=>$project,'lang'=>$lang])).'">'.$e($labels['analysis']).'</a></p>';
 if(!$reports)echo '<p>'.$e($labels['empty']).'</p>';
 foreach($reports as $r){$link='/aivisiory/seo-action-workspace?'.http_build_query(['project_id'=>$project,'url_id'=>(int)$r['url_id'],'check_id'=>(int)$r['check_id'],'lang'=>$lang]);echo '<article><strong>'.$e($r['url']).'</strong><p><small>'.$e($labels['date']).': '.$e($r['checked_at']).' · '.$e($labels['issues']).': '.(int)$r['issues'].' · '.$e($labels['passed']).': '.(int)$r['passed'].'</small></p>'.\AIVisiory\Seo\ReportListText::savedLink($project,(int)$r['url_id'],(int)$r['check_id'],$lang).' · <a href="'.$e($link).'">'.$e($labels['open']).' →</a></article>';}
 echo '</main></body></html>';
}catch(InvalidArgumentException $e){http_response_code(422);echo htmlspecialchars($labels['invalid'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
catch(Throwable $e){error_log('SEO reports: '.get_class($e));$code=Security::errorCode($e);$status=in_array($code,[401,403],true)?$code:503;http_response_code($status);echo htmlspecialchars($labels[$status===401?'unauthenticated':($status===403?'denied':'unavailable')],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
