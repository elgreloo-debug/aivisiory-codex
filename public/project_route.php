<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Google/ProjectReports.php';
// Route the canonical project URL into the existing tenant-scoped workspace.
require_once __DIR__.'/../src/Security.php';
\AIVisiory\Security\Security::headers();
$path=(string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);

// New analysis begins with an explicit project. Saved report links retain their scope.
if(rtrim($path,'/')==='/aivisiory/analysis-workspace'){
 if(($_GET['google']??null)==='1'){
  require __DIR__.'/../src/Google/ReportScreen.php';
  exit;
 }
 if(isset($_GET['project_id']) || isset($_SERVER['HTTP_X_WORKSPACE_RETURN'])){
  require __DIR__.'/analysis_workspace.php';
  exit;
 }
 if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);exit;}
 require_once __DIR__.'/../src/SessionGuard.php';
 require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
 require_once __DIR__.'/../src/LocalAnalysis/WorkspaceText.php';
 header('Cache-Control: no-store');
 header('Content-Type: text/html; charset=UTF-8');
 session_start(\AIVisiory\Security\Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
 $lang=\AIVisiory\LocalAnalysis\WorkspaceText::locale($_GET['lang']??$_SESSION['locale']??'en');
 $page=filter_var($_GET['project_page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]]);
 if(!$page){http_response_code(422);exit;}
 try{
  $db=\AIVisiory\Security\SessionGuard::touchAndConnect();
  $id=\AIVisiory\Security\Security::requireIdentity($_SESSION);
  $projectPage=\AIVisiory\Dashboard\ProjectRepository::activePage($db,$id['tenant_id'],$id['user_id'],$page);
  $csrf=\AIVisiory\Security\Security::csrfToken();
 }catch(Throwable $error){\AIVisiory\Security\SessionGuard::pageFailure($error,$lang);}
 $t=\AIVisiory\LocalAnalysis\WorkspaceText::get($lang);
 $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
 $chooseDomain=match($lang){
 'ru'=>'Выберите домен для анализа',
 'uk'=>'Виберіть домен для аналізу',
 default=>'Choose a domain to analyze',
}; ?>
<!doctype html><html lang="<?=$e($lang)?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$e($chooseDomain)?> | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/analysis-workspace.css">
<link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script><body><main class="shell"><header><a class="brand" href="/aivisiory/dashboard?lang=<?=$e($lang)?>">AIVisiory<span>.com</span></a>
<nav><?php foreach(['en'=>'EN','ru'=>'RU','uk'=>'UA'] as $code=>$label): ?><a href="?lang=<?=$code?>"><?=$label?></a> <?php endforeach; ?></nav><section class="panel project-tools"><form method="get" action="/aivisiory/analysis-workspace"><input type="hidden" name="lang" value="<?=$e($lang)?>"><label for="project-selector"><?=$e($t['project'])?></label><div class="line"><select id="project-selector" name="project_id" required autocomplete="off"><option value="" disabled selected><?=$e($chooseDomain)?></option><?php foreach($projectPage['items'] as $p):?><option value="<?=(int)$p['id']?>"><?=$e($p['hostname'])?></option><?php endforeach;?></select><button type="submit"<?=$projectPage['items']?'':' disabled'?>><?=$e($t['choose'])?></button></div></form>
<?php if($projectPage['pages']>1):?><nav class="pagination"><?php foreach([[$projectPage['page']-1,'previous'],[$projectPage['page']+1,'next']] as [$p,$key]):if($p<1||$p>$projectPage['pages'])continue;?><a href="<?=$e('/aivisiory/analysis-workspace?'.http_build_query(['lang'=>$lang,'project_page'=>$p]))?>"><?=$e($t[$key])?> (<?=$p?>)</a><?php endforeach;?></nav><?php endif;?>
<details<?=$projectPage['total']?'':' open'?>><summary><?=$e($t['create'])?></summary><form method="post" action="/aivisiory/project-create"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="return_to" value="domain-picker"><input type="hidden" name="lang" value="<?=$e($lang)?>"><label><?=$e($t['domain'])?><input name="hostname" required maxlength="253" placeholder="example.com"></label><button><?=$e($t['create'])?></button><?=\AIVisiory\Google\ProjectReports::createButton($lang)?></form></details></section></header>
<h1><?=$e($chooseDomain)?></h1><p class="page-purpose"><?=match($lang){'ru'=>'Выберите сайт или создайте проект, чтобы собрать его страницы, проверки и рекомендации в одном месте.','uk'=>'Виберіть сайт або створіть проєкт, щоб зібрати його сторінки, перевірки та рекомендації в одному місці.',default=>'Choose a site or create a project to keep its pages, checks and recommendations together.'}?></p>
<?php if(\AIVisiory\Google\ProjectReports::client()):?>
<a href="?google=1&amp;lang=<?=$lang?>"><?=$e(match($lang){'ru'=>'Выбрать сайт из Google','uk'=>'Вибрати сайт із Google',default=>'Choose a site from Google'})?></a>
<?php endif;?>

</main></body></html>
<?php
 exit;
}
$prefix='/aivisiory/dashboard/projects/';
if(!str_starts_with($path,$prefix)) {http_response_code(404);exit('Not found');}
$segment=substr($path,strlen($prefix));
if(!preg_match('~^([1-9][0-9]*)/?$~D',$segment,$match)) {http_response_code(404);exit('Not found');}
$projectId=filter_var($match[1],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if($projectId===false){http_response_code(404);exit('Not found');}
// The path is authoritative; a query parameter cannot switch the project.
$_GET['project_id']=$projectId;
require __DIR__.'/analysis_workspace.php';
