<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Seo/ReportListText.php';
require_once __DIR__.'/../src/Dashboard/RecentReports.php';
use AIVisiory\Dashboard\RecentReports;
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
 if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$tenant,$user,$project))throw new RuntimeException('FORBIDDEN');
 $requested=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
 if(!$requested)throw new InvalidArgumentException('INVALID_PAGE');
 $actions=($_GET['actions']??'')==='1';
 if($actions){
  [$labels['title'],$labels['empty']]=match($lang){
   'ru'=>['Рекомендации по страницам','Нет сохранённых проверок с проблемами.'],
   'uk'=>['Рекомендації для сторінок','Немає збережених перевірок із проблемами.'],
   default=>['Page recommendations','No saved checks with issues.']
  };
 }
 $result=RecentReports::pageForProject($db,$tenant,$user,$project,$requested,50,'',$actions?'issues':'all');
 $reports=$result['rows'];
 $page=$result['page'];
 $pages=$result['pages'];
 $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 echo '<!doctype html><html lang="'.$e($lang).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — '.$e($labels['title']).'</title><link rel="stylesheet" href="/aivisiory/assets/css/page-seo_reports.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head><body><main><a href="/aivisiory/dashboard?project_id='.$project.'&amp;lang='.$e($lang).'">'.$e($labels['back']).'</a><h1>'.$e($labels['title']).'</h1>';
 echo '<p><a href="/aivisiory/analysis-workspace?'.$e(http_build_query(['project_id'=>$project,'lang'=>$lang])).'">'.$e($labels['analysis']).'</a></p>';
 if(!$reports)echo '<p>'.$e($labels['empty']).'</p>';
 foreach($reports as $r){$link='/aivisiory/seo-action-workspace?'.http_build_query(['project_id'=>$project,'url_id'=>(int)$r['url_id'],'check_id'=>(int)$r['check_id'],'lang'=>$lang]);echo '<article><strong>'.$e($r['url']).'</strong><p><small>'.$e($labels['date']).': '.$e($r['checked_at']).' · '.$e($labels['issues']).': '.(int)$r['issues'].' · '.$e($labels['passed']).': '.(int)$r['passed'].'</small></p>'.\AIVisiory\Seo\ReportListText::savedLink($project,(int)$r['url_id'],(int)$r['check_id'],$lang).' · <a href="'.$e($link).'">'.$e($labels['open']).' →</a></article>';}
 if($pages>1){
  [$previous,$next]=match($lang){
   'ru'=>['Предыдущая страница','Следующая страница'],
   'uk'=>['Попередня сторінка','Наступна сторінка'],
   default=>['Previous page','Next page']
  };
  echo '<nav aria-label="'.$e($labels['title']).'">';
  foreach([-1,0,1] as $step){
   $target=$page+$step;
   if(!$step){echo ' <span aria-current="page">'.$page.' / '.$pages.'</span> ';continue;}
   if($target<1||$target>$pages)continue;
   $href='/aivisiory/seo-reports?'.http_build_query(['project_id'=>$project,'lang'=>$lang,'page'=>$target]+($actions?['actions'=>1]:[]));
   echo '<a rel="'.($step<0?'prev':'next').'" href="'.$e($href).'">'.($step<0?$previous:$next).'</a>';
  }
  echo '</nav>';
 }
 echo '</main></body></html>';
}catch(InvalidArgumentException $e){http_response_code(422);echo htmlspecialchars($labels['invalid'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
catch(Throwable $e){error_log('SEO reports: '.get_class($e));$code=Security::errorCode($e);$status=in_array($code,[401,403],true)?$code:503;http_response_code($status);echo htmlspecialchars($labels[$status===401?'unauthenticated':($status===403?'denied':'unavailable')],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
