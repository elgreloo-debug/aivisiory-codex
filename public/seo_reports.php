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

$lang=\AIVisiory\Seo\ReportListText::locale($_GET['lang']??null);$labels=\AIVisiory\Seo\ReportListText::words($lang);
Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);header('Allow: GET');exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 $db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);
 session_write_close();
 $project=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if($project===false||$project===null)throw new InvalidArgumentException('Invalid project');
 $tenant=(int)$identity['tenant_id'];$user=(int)$identity['user_id'];
 if(!\AIVisiory\Dashboard\ProjectRepository::activeProject($db,$tenant,$user,$project))throw new RuntimeException('FORBIDDEN');
 $requested=filter_var($_GET['archive_page']??$_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
 if(!$requested)throw new InvalidArgumentException('INVALID_PAGE');
 $actions=($_GET['actions']??'')==='1';
 if($actions){
  [$labels['title'],$labels['empty']]=match($lang){
   'ru'=>['Рекомендации по страницам','Нет сохранённых проверок с проблемами.'],
   'uk'=>['Рекомендації для сторінок','Немає збережених перевірок із проблемами.'],
   default=>['Page recommendations','No saved checks with issues.']
  };
 }
 require_once __DIR__.'/../src/Ui/ProjectBar.php';
 $controls=\AIVisiory\Ui\Grid::live(['archive_page'=>$requested]+$_GET,$lang,50,
   ['date'=>$labels['date'],'url'=>'URL','score'=>'HTML','issues'=>$labels['issues'],'passed'=>$labels['passed']],'archive');
 $sort=['date'=>['oldest','newest'],'url'=>['url','url_desc'],'score'=>['low_score','score'],'issues'=>['fewest_issues','most_issues'],'passed'=>['fewest_passed','passed']][$controls->sort][(int)($controls->direction==='DESC')];
 $result=RecentReports::pageForProject($db,$tenant,$user,$project,$requested,50,$controls->search,$actions?'issues':'all','','',$sort,$controls->blocks);
 if($result['page']!==$requested){
  $controls=\AIVisiory\Ui\Grid::live(['archive_page'=>$result['page']]+$_GET,$lang,50,$controls->labels(),'archive');
 }
 $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 $rows='';
 foreach($result['rows'] as $r){
  $link='/aivisiory/seo-action-workspace?'.http_build_query(['project_id'=>$project,'url_id'=>(int)$r['url_id'],'check_id'=>(int)$r['check_id'],'lang'=>$lang]);
  $rows.='<tr data-row-id="'.(int)$r['check_id'].'"><td>'.$e($r['url']).'</td><td>'.$e($r['checked_at']).'</td><td>'
   .\AIVisiory\Ui\CheckScore::badge($r,$lang).'</td><td>'.(int)$r['issues'].'</td><td>'.(int)$r['passed'].'</td><td>'
   .\AIVisiory\Seo\ReportListText::savedLink($project,(int)$r['url_id'],(int)$r['check_id'],$lang)
   .' · <a href="'.$e($link).'">'.$e($labels['open']).' →</a></td></tr>';
 }
 $table=$controls->liveTable(['lang'=>$lang,'project_id'=>$project,'actions'=>(int)$actions],$result['total'],$labels['title'],
   ['url'=>'URL','date'=>$labels['date'],'score'=>'HTML / 100','issues'=>$labels['issues'],'passed'=>$labels['passed'],'actions'=>$labels['open']],
   $rows,$labels['empty'],['ru'=>'Поиск по URL','uk'=>'Пошук за URL','en'=>'Search by URL'][$lang]);
 if($controls->fragment){echo $table;exit;}
 $projects=\AIVisiory\Ui\ProjectBar::options($db,$tenant,$user,$project);
 echo '<!doctype html><html lang="'.$e($lang).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — '.$e($labels['title']).'</title><link rel="stylesheet" href="/aivisiory/assets/css/page-seo_reports.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script><link rel="stylesheet" href="/aivisiory/assets/css/grid.css"></head><body><main>'.\AIVisiory\Ui\ProjectBar::render($projects,$project,$lang,$actions?'actions':'reports').'<a href="/aivisiory/dashboard?project_id='.$project.'&amp;lang='.$e($lang).'">'.$e($labels['back']).'</a><h1>'.$e($labels['title']).'</h1><p class="page-purpose">'.(match($lang){'ru'=>'Просмотрите сохранённые проверки страниц и выберите, какие ошибки исправить в первую очередь.','uk'=>'Перегляньте збережені перевірки сторінок і виберіть, які помилки виправити першими.',default=>'Review saved page checks and decide which issues to fix first.'}).'</p>';
 echo '<p><a href="/aivisiory/analysis-workspace?'.$e(http_build_query(['project_id'=>$project,'lang'=>$lang])).'">'.$e($labels['analysis']).'</a></p>';
 echo $table.'</main></body></html>';
}catch(InvalidArgumentException $e){http_response_code(422);echo htmlspecialchars($labels['invalid'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
catch(Throwable $e){error_log('SEO reports: '.get_class($e));$code=Security::errorCode($e);$status=in_array($code,[401,403],true)?$code:503;http_response_code($status);echo htmlspecialchars($labels[$status===401?'unauthenticated':($status===403?'denied':'unavailable')],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
