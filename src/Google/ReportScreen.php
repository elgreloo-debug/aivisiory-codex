<?php
declare(strict_types=1);
use AIVisiory\Google\ProjectReports;
use AIVisiory\Security\{Security,SessionGuard};
use AIVisiory\LocalAnalysis\{LocalReportStore,WorkspaceText};
use AIVisiory\Dashboard\ProjectRepository;
require_once __DIR__.'/ProjectReports.php';
require_once __DIR__.'/../SessionGuard.php';
require_once __DIR__.'/../Dashboard/ProjectRepository.php';
require_once __DIR__.'/../LocalAnalysis/LocalReportStore.php';
require_once __DIR__.'/../LocalAnalysis/WorkspaceText.php';

header('Cache-Control: private, no-store');
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) { http_response_code(405); exit; }
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off'));
try {
    $db=SessionGuard::touchAndConnect();
    $tenant=$_SESSION['tenant_id'];
    $user=$_SESSION['user_id'];
    $project=filter_var($_GET['project_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $client=ProjectReports::client();
    if (!$client || !$project || !($active=ProjectRepository::activeProject($db,$tenant,$user,$project))) {
        throw new RuntimeException('FORBIDDEN');
    }
    $host=$active['hostname'];
    $lang=WorkspaceText::locale($_GET['lang']??'en');
    $csrf=Security::csrfToken();
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        Security::requireCsrf($_POST['csrf']??null);
        if (!is_string($_POST['source']??null) || !is_string($_POST['key']??null)) throw new InvalidArgumentException();
        ProjectReports::save($db,$tenant,$project,$user,$host,$_POST['source'],$_POST['key']);
        http_response_code(204); exit;
    }
    $number=static function(string $key,int $default):int {
        $value=filter_var($_GET[$key]??$default,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
        if ($value===false) throw new InvalidArgumentException();
        return $value;
    };
    $page=$number('url_id',0);
    $url=ProjectReports::target($db,$tenant,$project,$host,$page);
    $choices=ProjectReports::choices($db,$tenant,$project,$user);
    $config=compact('client','host','project','lang','csrf','page','url','choices');
    if (isset($_GET['list'])) {
        if (!is_string($_GET['q']??'')) throw new InvalidArgumentException();
        $rows=LocalReportStore::page($db,$tenant,$user,$project,'urls',$number('page',1),$_GET['q']??'');
        header('Content-Type: application/json');
        echo json_encode($rows,JSON_THROW_ON_ERROR); exit;
    }
    if (isset($_GET['check'])) {
        Security::requireCsrf($_SERVER['HTTP_X_REPORT_SESSION']??null);
        header('Content-Type: application/json');
        echo json_encode(['url'=>$url,'host'=>$host],JSON_THROW_ON_ERROR); exit;
    }
} catch (Throwable $e) {
    $status=$e instanceof InvalidArgumentException ? 422 : Security::errorCode($e);
    http_response_code($status===500?503:$status); exit;
}
session_write_close();
header('Content-Type: text/html; charset=utf-8');
header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://accounts.google.com/gsi/client; style-src 'self' 'sha256-RU4sU0AaS8IBGZx8XrGt/pa9A5SLA3dQszGeqT5L3Kw=' https://accounts.google.com/gsi/style; frame-src https://accounts.google.com; connect-src 'self' https://accounts.google.com https://www.googleapis.com https://analyticsadmin.googleapis.com https://analyticsdata.googleapis.com; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
$e=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$t=WorkspaceText::get($lang);
?>
<!doctype html><html lang="<?=$lang?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$e($host)?> · Google · AIVisiory</title>
<link rel="stylesheet" href="/aivisiory/assets/css/analysis-workspace.css">
<link rel="stylesheet" href="/aivisiory/assets/css/google-reports.css">
<main>
<header><a class="brand" href="/aivisiory/analysis-workspace?project_id=<?=$project?>&amp;lang=<?=$lang?>">← AIVisiory · <?=$e($t['title'])?></a>
<a href="/aivisiory/analysis-workspace?lang=<?=$lang?>"><?=$e(match($lang){'ru'=>'Сменить проект','uk'=>'Змінити проєкт',default=>'Switch project'})?></a></header>
<h1><?=$e($host)?></h1>
<section class="panel">
<form id="find" class="line"><label><?=$e($t['search'])?><input type="search" maxlength="200" name="q"></label>
<button><?=$e($t['apply'])?></button></form>
<div class="line"><label><?=$e(match($lang){'ru'=>'Весь проект или отдельная страница','uk'=>'Увесь проєкт або окрема сторінка',default=>'Entire project or one page'})?><select id="target"></select></label>
<button id="prev" class="secondary"><?=$e($t['previous'])?></button><span id="count"></span>
<button id="next" class="secondary"><?=$e($t['next'])?></button></div>
<p id="scope" role="status"></p></section>
<p id="intro"></p>
<div class="sources"><section class="panel" id="gsc"><h2>Google Search Console</h2></section>
<section class="panel" id="ga4"><h2>Google Analytics 4</h2></section></div>
<script type="application/json" id="report-config"><?=json_encode($config,JSON_HEX_TAG|JSON_THROW_ON_ERROR)?></script>
<script src="/aivisiory/assets/js/google-reports.js?v=<?=substr(hash_file('sha256',__DIR__.'/../../public/assets/js/google-reports.js'),0,12)?>"></script>
<script src="https://accounts.google.com/gsi/client" async defer></script>
</main></html>
