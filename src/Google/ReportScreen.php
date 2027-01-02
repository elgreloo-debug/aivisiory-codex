<?php
declare(strict_types=1);
use AIVisiory\Google\ProjectReports;
use AIVisiory\Security\{Security,SessionGuard};
use AIVisiory\LocalAnalysis\WorkspaceText;
use AIVisiory\Dashboard\ProjectRepository;
require_once __DIR__.'/ProjectReports.php';
require_once __DIR__.'/../Dashboard/ProjectCreator.php';
require_once __DIR__.'/../SessionGuard.php';
require_once __DIR__.'/../Dashboard/ProjectRepository.php';
require_once __DIR__.'/../Dashboard/UrlIntake.php';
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
    if (isset($_GET['list']) && ($_SERVER['REQUEST_METHOD']!=='GET' || $_GET['list']!=='1' || !$project
        || array_diff(array_keys($_GET),['google','lang','project_id','url_id','list','q','page','snapshot','sort','dir']))) {
        throw new InvalidArgumentException();
    }
    if (!isset($_GET['project_id']) && $client) {
        $lang=WorkspaceText::locale($_GET['lang']??'en');
        $csrf=Security::csrfToken();
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            Security::requireCsrf($_POST['csrf']??null);
            if (!is_string($_POST['domain']??null)) throw new InvalidArgumentException();
            $host=\AIVisiory\Dashboard\ProjectCreator::normalizeHost($_POST['domain']);
            $q=$db->prepare('SELECT id FROM projects WHERE tenant_id=? AND hostname=?');
            $q->execute([$tenant,$host]);
            $project=(int)$q->fetchColumn();
            if (!$project) {
                $project=\AIVisiory\Dashboard\ProjectCreator::create($db,$tenant,$user,$host);
            }
            if (!ProjectRepository::activeProject($db,$tenant,$user,$project)) throw new RuntimeException('FORBIDDEN');
            header('Content-Type: application/json');
            echo json_encode(['project'=>$project,'host'=>$host,'choices'=>ProjectReports::choices($db,$tenant,$project,$user)],JSON_THROW_ON_ERROR);
            exit;
        }
        $project=$page=0;
        $url=$host='';
        $choices=[];
        $config=compact('client','host','project','lang','csrf','page','url','choices');
    } else {
        if (!$client || !$project || !($active=ProjectRepository::activeProject($db,$tenant,$user,$project))) {
            throw new RuntimeException('FORBIDDEN');
        }
        $host=$active['hostname'];
        $lang=WorkspaceText::locale($_GET['lang']??'en');
        $csrf=Security::csrfToken();
        if (($_GET['psi']??null)==='1') {
            require_once __DIR__.'/PageSpeedPanel.php';
            $psi=new \AIVisiory\Google\ClientPageSpeed($db,$tenant,$user,$project);
            $isPost=$_SERVER['REQUEST_METHOD']==='POST';
            $page=filter_var(($isPost?$_POST['page']??0:$_GET['url_id']??0),FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            if($page===false)throw new InvalidArgumentException();
            $url=ProjectReports::target($db,$tenant,$project,$host,$page);
            if($isPost)\AIVisiory\Google\PageSpeedPanel::post($psi,$project,$lang,true);
            if(($_SERVER['HTTP_X_PAGESPEED_PANEL']??'')==='1'){
                header('Content-Type: text/html; charset=utf-8');
                \AIVisiory\Google\PageSpeedPanel::render($psi,$project,['id'=>$page,'url'=>$url],$csrf,$lang,true,true);
                exit;
            }
            header('Location: /aivisiory/analysis-workspace?'.http_build_query(['google'=>1,'project_id'=>$project,'lang'=>$lang,'url_id'=>$page]).'#pagespeed-connect',true,303);
            exit;
        }
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            Security::requireCsrf($_POST['csrf']??null);
            if (isset($_POST['trend'])) {
                require_once __DIR__.'/TrendHistory.php';
                $rows=\AIVisiory\Google\TrendHistory::run($db,$tenant,$project,$user,$_POST);
                header('Content-Type: application/json');
                echo json_encode(['history'=>$rows],JSON_THROW_ON_ERROR);
                exit;
            }
            if (isset($_POST['page_url'])) {
                $target=$_POST['page_url'];
                if (!is_string($target) || !ProjectReports::matches($target,$host)) throw new InvalidArgumentException();
                \AIVisiory\Dashboard\UrlIntake::store($db,$tenant,$user,$project,[$target]);
                header('Content-Type: application/json');
                $q=$db->prepare('SELECT id FROM project_urls WHERE tenant_id=? AND project_id=? AND url_hash=UNHEX(SHA2(?,256))');
                $q->execute([$tenant,$project,$target]);
                $savedId=$q->fetchColumn();
                if(!$savedId)throw new InvalidArgumentException();
                echo json_encode(['saved'=>true,'id'=>(string)$savedId]); exit;
            }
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
        if (isset($_GET['list'])) {
            foreach (['q','sort','dir','lang'] as $field)
                if (isset($_GET[$field]) && !is_string($_GET[$field])) throw new InvalidArgumentException();
            foreach (['page','snapshot','project_id'] as $field)
                if (isset($_GET[$field]) && (!is_string($_GET[$field]) || !preg_match('/^[1-9][0-9]{0,18}$/D',$_GET[$field])
                    || (string)(int)$_GET[$field]!==$_GET[$field])) throw new InvalidArgumentException();
            session_write_close();
            $rows=ProjectReports::pages($db,$tenant,$project,$host,$number('page',1),$_GET['q']??'',
                $_GET['sort']??'id',$_GET['dir']??'desc',$number('snapshot',0));
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($rows,JSON_THROW_ON_ERROR); exit;
        }
        $choices=ProjectReports::choices($db,$tenant,$project,$user);
        $config=compact('client','host','project','lang','csrf','page','url','choices');
        if (!isset($_GET['check']) && getenv('AIVISIORY_SERP_REPORTS')==='1') {
            require_once __DIR__.'/SavedSearchTable.php';
            $savedSearch=AIVisiory\Google\SavedSearchTable::render($db,$tenant,$user,$project,$host,$lang,$_GET);
            if (($_GET['serp_fragment']??null)==='1') {
                header('Content-Type: text/html; charset=utf-8');
                echo $savedSearch;
                exit;
            }
        }
        if (isset($_GET['check'])) {
            Security::requireCsrf($_SERVER['HTTP_X_REPORT_SESSION']??null);
            header('Content-Type: application/json');
            $response=compact('url','host','choices');
            if (($_GET['impact']??'')==='1' && $page) {
                require_once __DIR__.'/FixWindow.php';
                $edit=$_SERVER['HTTP_X_REPORT_EDIT_DATE']??null;
                $response['window']=$edit===null
                    ? \AIVisiory\Google\FixWindow::forPage($db,$tenant,$project,$page,$url)
                    : \AIVisiory\Google\FixWindow::forEdit($edit);
            }
            echo json_encode($response,JSON_THROW_ON_ERROR); exit;
        }
    }
} catch (Throwable $e) {
    $status=$e instanceof InvalidArgumentException ? 422 : Security::errorCode($e);
    http_response_code($status===500?503:$status); exit;
}
$psiHtml='';
if($project){
    require_once __DIR__.'/PageSpeedPanel.php';
    ob_start();
    \AIVisiory\Google\PageSpeedPanel::render(new \AIVisiory\Google\ClientPageSpeed($db,$tenant,$user,$project),
        $project,['id'=>$page,'url'=>$url],$csrf,$lang,true,true);
    $psiHtml=ob_get_clean();
}
session_write_close();
header('Content-Type: text/html; charset=utf-8');
header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://accounts.google.com/gsi/client; style-src 'self' 'sha256-RU4sU0AaS8IBGZx8XrGt/pa9A5SLA3dQszGeqT5L3Kw=' https://accounts.google.com/gsi/style; frame-src https://accounts.google.com; connect-src 'self' https://accounts.google.com https://www.googleapis.com https://analyticsadmin.googleapis.com https://analyticsdata.googleapis.com https://merchantapi.googleapis.com; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
$e=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$t=WorkspaceText::get($lang);
?>
<!doctype html><html lang="<?=$lang?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$e($host)?> · Google · AIVisiory</title>
<link rel="stylesheet" href="/aivisiory/assets/css/analysis-workspace.css">
<link rel="stylesheet" href="/aivisiory/assets/css/google-reports.css?v=<?=substr(hash_file('sha256',__DIR__.'/../../public/assets/css/google-reports.css'),0,12)?>">
<link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script>
<main>
<header><a id="workspace" class="brand" href="/aivisiory/analysis-workspace?lang=<?=$lang?><?=$project?'&amp;project_id='.$project:''?>">← AIVisiory · <?=$e($t['title'])?></a>
<a href="/aivisiory/analysis-workspace?google=1&amp;lang=<?=$lang?>"><?=$e(match($lang){'ru'=>'Сменить проект','uk'=>'Змінити проєкт',default=>'Switch project'})?></a></header>
<h1 id="heading"><?=$e($host?:match($lang){'ru'=>'Выберите сайт из Google','uk'=>'Виберіть сайт із Google',default=>'Choose a site from Google'})?></h1>
<section id="google-connect" class="panel" <?=$project?'':'hidden'?> aria-labelledby="google-title">
<div>
<h2 id="google-title"><?=$e(match($lang){'ru'=>'Подключить Google','uk'=>'Підключити Google',default=>'Connect Google'})?></h2>
<p><?=$e(match($lang){
 'ru'=>'Войдите один раз для Search Console и Google Analytics 4. Нужен только доступ на чтение. Проверим домен и предложим выбор, если найдём несколько ресурсов.',
 'uk'=>'Увійдіть один раз для Search Console і Google Analytics 4. Потрібен лише доступ для читання. Перевіримо домен і запропонуємо вибір, якщо знайдемо кілька ресурсів.',
 default=>'Sign in once for Search Console and Google Analytics 4. We only request read access. We’ll check the domain and let you choose if multiple properties match.'
})?></p>
</div>
<button id="connect-google" type="button" aria-describedby="google-status"><?=$e(match($lang){'ru'=>'Войти через Google','uk'=>'Увійти через Google',default=>'Sign in with Google'})?></button>
<div id="google-options"><a href="#gsc">Search Console</a><a href="#ga4">Google Analytics 4</a></div>
<div id="google-status" role="status" aria-live="polite"></div>
</section>
<p id="intro"></p>
<form class="panel" id="setup" <?=$project?'hidden':''?>>
<div class="line"><label><?=$e($t['domain'])?>
<input id="domain" placeholder="example.com" maxlength="253" required></label>
<button id="open-project"><?=$e(match($lang){'ru'=>'Открыть или создать проект','uk'=>'Відкрити або створити проєкт',default=>'Open or create project'})?></button></div>
<p role="status" id="setup-status"><?=$e(match($lang){'ru'=>'Подключите GSC, GA4 или Merchant Center ниже и выберите ресурс. Можно также указать домен вручную.','uk'=>'Підключіть GSC, GA4 або Merchant Center нижче й виберіть ресурс. Також можна вказати домен вручну.',default=>'Connect GSC, GA4 or Merchant Center below and pick a resource, or enter the domain manually.'})?></p></form>
<section class="panel" id="saved-pages" <?=$project?'':'hidden'?>>
<form id="find" class="line" role="search">
<label><?=$e($t['search'])?><input type="search" maxlength="200" name="q" autocomplete="off" aria-controls="target"></label>
<label><?=$e(match($lang){'ru'=>'Сортировка','uk'=>'Сортування',default=>'Sort by'})?>
<select id="saved-order" name="order" aria-controls="target">
<option value="id_desc"><?=$e(match($lang){'ru'=>'Сначала новые','uk'=>'Спочатку нові',default=>'Newest first'})?></option>
<option value="id_asc"><?=$e(match($lang){'ru'=>'Сначала старые','uk'=>'Спочатку старі',default=>'Oldest first'})?></option>
<option value="url_asc">URL · A → Z</option>
<option value="url_desc">URL · Z → A</option>
</select></label>
<button type="submit"><?=$e($t['apply'])?></button></form>
<div class="line saved-window"><label><?=$e(match($lang){'ru'=>'Весь проект или отдельная страница','uk'=>'Увесь проєкт або окрема сторінка',default=>'Entire project or one page'})?><select id="target"></select></label>
<span id="count" role="status" aria-atomic="true"></span>
<button id="prev" type="button" class="secondary" aria-controls="target" hidden><span aria-hidden="true">↑</span> <?=$e(match($lang){'ru'=>'Свернуть','uk'=>'Згорнути',default=>'Show fewer'})?></button>
<button id="next" type="button" class="secondary" aria-controls="target" hidden><span aria-hidden="true">↓</span> <?=$e(match($lang){'ru'=>'Показать ещё','uk'=>'Показати ще',default=>'Show more'})?></button></div>
<form class="line" id="direct"><label><?=$e(match($lang){'ru'=>'URL страницы (пустое поле — главная)','uk'=>'URL сторінки (порожнє поле — головна)',default=>'Page URL (blank for homepage)'})?><input type="url" id="direct-url" maxlength="2048"></label>
<button><?=$e(match($lang){'ru'=>'Анализировать страницу','uk'=>'Аналізувати сторінку',default=>'Analyze page'})?></button></form>
<p id="scope" role="status"></p></section>
<h2 id="traffic"><?=$e(match($lang){"ru"=>"Источники трафика","uk"=>"Джерела трафіку",default=>"Traffic sources"})?></h2>
<p><?=$e(match($lang){"ru"=>"Выберите проект или страницу выше. В отчёте GA4 откройте источник или кампанию, в Search Console — поисковые запросы.","uk"=>"Виберіть проєкт або сторінку вище. У звіті GA4 відкрийте джерело чи кампанію, у Search Console — пошукові запити.",default=>"Choose a project or page above. Open sources or campaigns in GA4 and queries in Search Console."})?></p>
<div class="sources"><section class="panel" id="ga4"><h2>Google Analytics 4</h2></section>
<section class="panel" id="gsc"><h2>Google Search Console</h2></section></div>
<?php if(isset($savedSearch)):?><section class="panel" id="saved-search" <?=$url?'hidden':''?>><?=$savedSearch?></section><?php endif;?>
<section class="panel" id="traffic-evidence" hidden></section>
<section class="panel" id="merchant"><h2>Google Merchant Center</h2></section>
<div id="google-speed">
<?php if(!$project):?><section class="panel" id="speed-placeholder"><h2>Google PageSpeed Insights</h2>
<p><?=$e(match($lang){'ru'=>'Откройте проект выше, чтобы добавить личный ключ.','uk'=>'Відкрийте проєкт вище, щоб додати особистий ключ.',default=>'Open a project above to add your own key.'})?></p></section><?php endif?>
<?=$psiHtml?></div><p id="google-speed-status" role="status"></p>
<section id="google-pages" class="panel"></section>
<script type="application/json" id="report-config"><?=json_encode($config,JSON_HEX_TAG|JSON_THROW_ON_ERROR)?></script>
<script src="/aivisiory/assets/js/traffic-evidence.js?v=<?=substr(hash_file('sha256',__DIR__.'/../../public/assets/js/traffic-evidence.js'),0,12)?>"></script>
<script src="/aivisiory/assets/js/google-access.js?v=<?=substr(hash_file('sha256',__DIR__.'/../../public/assets/js/google-access.js'),0,12)?>"></script>
<script src="/aivisiory/assets/js/google-reports.js?v=<?=substr(hash_file('sha256',__DIR__.'/../../public/assets/js/google-reports.js'),0,12)?>"></script>
<script src="https://accounts.google.com/gsi/client" async defer></script>
</main></html>
