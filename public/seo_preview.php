<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Ui/Grid.php';
use AIVisiory\Ui\Grid;
require_once __DIR__.'/../src/Ui/CheckScore.php';
use AIVisiory\Ui\CheckScore;
require_once __DIR__.'/../src/Dashboard/HistoryReturn.php';
use AIVisiory\Dashboard\HistoryReturn;
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;

use AIVisiory\Dashboard\ProjectRepository;
require_once __DIR__.'/../src/Dashboard/DashboardLocalization.php';
require_once __DIR__.'/../src/Dashboard/SeoPreviewText.php';
$lang=\AIVisiory\Dashboard\DashboardLocalization::locale($_GET['lang']??null);
$copy=\AIVisiory\Dashboard\SeoPreviewText::copy($lang);
Security::headers();header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {$db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);}catch(Throwable $e){SessionGuard::pageFailure($e,$lang);}
function esc(string $value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
try {
 $selected=filter_var($_GET['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(isset($_GET['project_id'])&&!$selected){
  http_response_code(400);echo esc($copy['error']);exit;
 }
 if(!$selected){header('Location: /aivisiory/dashboard?lang='.$lang,true,303);exit;}
 if(!ProjectRepository::activeProject($db,$identity['tenant_id'],$identity['user_id'],$selected)){
   http_response_code(404);
   echo '<html lang="'.$lang.'"><meta charset="utf-8"><main><p role="alert">'.esc($copy['reportError']).'</p><a href="/aivisiory/dashboard?lang='.$lang.'">'.esc($copy['dashboard']).'</a></main></html>';
   exit;

 }
 $filters=isset($_GET['check_id'])?HistoryReturn::filters($_GET):[];
 $dashboard='/aivisiory/dashboard?'.http_build_query(['lang'=>$lang]+($selected?['project_id'=>$selected]:[])+$filters).(isset($_GET['check_id'])?'#recent-reports':'');
 $page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;$page=min($page,100000);
 $grid=Grid::live($_GET+['urls_page'=>$page],$lang,20,['date'=>['ru'=>'Дата','uk'=>'Дата','en'=>'Date'][$lang],'url'=>'URL','score'=>'HTML'],'urls');
 if($grid->fragment)session_write_close();
 $params=[$identity['tenant_id'],$selected];
 $where=' WHERE pu.tenant_id=? AND pu.project_id=?'.$grid->filter(['pu.url','pu.created_at'],$params);
 $count=$db->prepare('SELECT COUNT(*) FROM project_urls pu'.$where);
 $count->execute($params);
 $total=(int)$count->fetchColumn();
 $order=$grid->order(['date'=>'pu.created_at','url'=>'pu.url','score'=>'check_score'],'pu.id DESC');
 if($grid->sort==='score')$order='check_score IS NULL,'.$order;
 $stmt=$db->prepare('SELECT pu.id,pu.url,pu.created_at,c.passed,c.issues,'.CheckScore::VALUE.' AS check_score
      FROM project_urls pu '.CheckScore::LATEST.$where.' ORDER BY '.$order.' LIMIT '.$grid->limit.' OFFSET '.$grid->offset);
 $stmt->execute($params);
 $urls=$stmt->fetchAll(PDO::FETCH_ASSOC);
 ob_start();
 ?>
<?php foreach($urls as $item):?><tr data-row-id="<?= (int)$item['id'] ?>"><td><input type="checkbox" class="batch-url" value="<?= (int)$item['id'] ?>" aria-label="<?=$copy["selectUrl"]?><?= esc((string)$item['url']) ?>"></td><td class="url" id="url-<?= (int)$item['id'] ?>"><?= esc((string)$item['url']) ?></td><td><?=esc($item['created_at'])?></td><td><?=CheckScore::badge($item,$lang)?></td><td><div class="url-actions"><button type="button" class="url-check" aria-describedby="url-<?= (int)$item['id'] ?>" data-url-id="<?= (int)$item['id'] ?>"><?=$copy["check"]?></button> <button type="button" class="history" aria-describedby="url-<?= (int)$item['id'] ?>" data-url-id="<?= (int)$item['id'] ?>"><?=$copy["history"]?></button> <button type="button" class="diff" aria-describedby="url-<?= (int)$item['id'] ?>" data-url-id="<?= (int)$item['id'] ?>"><?=$copy["compare"]?></button></div></td></tr><?php endforeach;?>
 <?php
 $table=$grid->liveTable(['lang'=>$lang,'project_id'=>$selected],$total,$copy['pages'],
  ['select'=>['ru'=>'Выбор','uk'=>'Вибір','en'=>'Select'][$lang],'url'=>'URL','date'=>$grid->labels()['date'],'score'=>'HTML / 100','actions'=>$copy['action']],
  trim(ob_get_clean()),$copy['noUrls'],['ru'=>'URL или дата','uk'=>'URL або дата','en'=>'URL or date'][$lang]);
 if($grid->fragment){echo $table;exit;}
 require_once __DIR__.'/../src/Ui/ProjectBar.php';
 $projects=\AIVisiory\Ui\ProjectBar::options($db,$identity['tenant_id'],$identity['user_id'],$selected);
 $csrf=Security::csrfToken();
} catch(InvalidArgumentException $e){http_response_code(422);echo esc($copy['error']);exit;
} catch(Throwable $e){error_log('SEO preview unavailable: '.get_class($e));http_response_code(503);echo $copy['error'];exit;}
?>
<!doctype html><html lang="<?=$lang?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=$copy["title"]?></title><link rel="stylesheet" href="/aivisiory/assets/css/seo-preview.css"><script src="/aivisiory/assets/js/seo-check-text.js" defer></script><script src="/aivisiory/assets/js/seo-preview.js" defer></script><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/grid.css"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head>
<body><main class="wrap"><nav><a href="<?=esc($dashboard)?>">← <?=$copy["dashboard"]?></a><span>AIVisiory · SEO</span></nav>
<?php require_once __DIR__.'/../src/Navigation/Breadcrumbs.php'; echo \AIVisiory\Navigation\Breadcrumbs::render([\AIVisiory\Navigation\Breadcrumbs::home($lang),['label'=>$copy['dashboard'],'url'=>'/aivisiory/dashboard?lang='.$lang.($selected?'&project_id='.(int)$selected:'')],['label'=>$copy['heading']]],$lang); ?><h1><?=$copy["heading"]?></h1><p class="muted"><?=$copy["intro"]?></p>
<form method="get" class="picker"><label for="project_id"><?=$copy["project"]?></label><select name="project_id" id="project_id">
<?php foreach($projects as $project):?><option value="<?= (int)$project['id'] ?>" <?= (int)$project['id']===$selected?'selected':'' ?>><?= esc((string)$project['hostname']) ?></option><?php endforeach; ?></select><input type="hidden" name="lang" value="<?=$lang?>"><button type="submit"><?=$copy["open"]?></button></form>
<?php if(!$projects):?><section class="panel"><p><?=$copy["noProjects"]?></p><a href="<?=esc($dashboard)?>"><?=$copy["projects"]?></a></section><?php elseif(!$total && $grid->search===''):?><section class="panel"><p><?=$copy["noUrls"]?></p><a href="<?=esc($dashboard)?>"><?=$copy["addUrls"]?></a></section><?php else:?>
<section class="panel"><h2><?=$copy["bulk"]?></h2><p class="muted"><?=$copy["help"]?></p><div id="queue-summary"  role="status" aria-live="polite"><?=$copy["stats"]?></div><div class="batch-actions"><button type="button" id="batch-start"><?=$copy["start"]?></button> <button type="button" id="queue-refresh"><?=$copy["refresh"]?></button></div><div id="batch-result" aria-live="polite"></div></section><section class="panel" tabindex="0" aria-labelledby="page-list"><h2 id="page-list"><?=$copy["pages"]?></h2><label><input type="checkbox" id="select-visible"><?=$copy["choose"]?></label><?=$table?>

</section>
<section class="panel" id="result" tabindex="-1" aria-live="polite"><h2><?=$copy["result"]?></h2><p class="muted"><?=$copy["prompt"]?></p></section>
<?php endif;?></main><script type="application/json" id="seo-config"><?= json_encode(['copy'=>$copy,'project_id'=>(int)$selected,'csrf'=>$csrf,'endpoint'=>'/aivisiory/page-check-enqueue','job_endpoint'=>'/aivisiory/page-check-job','history_endpoint'=>'/aivisiory/page-check-history','diff_endpoint'=>'/aivisiory/page-check-diff','batch_endpoint'=>'/aivisiory/seo-batch-enqueue','summary_endpoint'=>'/aivisiory/seo-queue-summary'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?></script></body></html>
