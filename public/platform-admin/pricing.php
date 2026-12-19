<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Security.php';require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Platform/PlatformAuth.php';require_once __DIR__.'/../../src/Platform/PriceDrafts.php';require_once __DIR__.'/../../src/Platform/AdminLocale.php';require_once __DIR__.'/../../src/Navigation/Breadcrumbs.php';
use AIVisiory\Security\Security;use AIVisiory\Infrastructure\Db;use AIVisiory\Platform\PlatformAuth;use AIVisiory\Platform\PriceDrafts;use AIVisiory\Platform\AdminLocale;use AIVisiory\Navigation\Breadcrumbs;
Security::headers();header('Cache-Control: no-store');header('Content-Type: text/html; charset=utf-8');
if(!in_array($_SERVER['REQUEST_METHOD']??'', ['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
$lang=AdminLocale::resolve($_GET['lang']??$_POST['lang']??'ru');$t=AdminLocale::copy('pricing',$lang);
session_name('AIVISIORY_PLATFORM');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try{$identity=PlatformAuth::requireSession($_SESSION);$db=Db::connect();$q=$db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=?');$q->execute([$identity['id']]);$admin=$q->fetch(PDO::FETCH_ASSOC);if(!$admin||(int)$admin['enabled']!==1||$admin['role']!=='owner'||$identity['role']!=='owner')throw new RuntimeException('FORBIDDEN');}catch(Throwable $e){http_response_code(403);exit($t['denied']);}
$services=json_decode((string)file_get_contents(__DIR__.'/../../config/services.json'),true,512,JSON_THROW_ON_ERROR);$ids=PriceDrafts::serviceIds(__DIR__.'/../../config/services.json');$message='';$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){try{Security::requireCsrf($_POST['csrf']??null);$draft=PriceDrafts::validate((string)($_POST['service_id']??''),(string)($_POST['cost_usd']??''),(string)($_POST['price_usd']??''),$ids);$rev=(string)($_POST['revision']??'');if(!preg_match('/^(0|[1-9][0-9]{0,9})$/D',$rev))throw new InvalidArgumentException('INVALID_REVISION');PriceDrafts::save($db,$draft,(int)$identity['id'],(int)$rev);$message=$t['saved'];}catch(Throwable $e){error_log('Price draft update failed: '.get_class($e));$error=$t['error'];}}
try{$drafts=PriceDrafts::all($db);}catch(Throwable $e){http_response_code(503);exit($t['unavailable']);}
$h=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$usd=static fn(mixed $n):string=>number_format((int)$n/1000000,6,'.','');
$crumbs=Breadcrumbs::render([Breadcrumbs::home(),['label'=>$t['back'],'url'=>'/aivisiory/admin?lang='.$lang],['label'=>$t['crumb']]]);
?>
<!doctype html>
<html lang="<?= $h($lang) ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>AIVisiory — <?= $h($t['title']) ?></title>
<link rel="stylesheet" href="/aivisiory/assets/css/page-platform-admin-pricing.css">
<link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/approved-workspace-v813.css"><?=\AIVisiory\Platform\PlatformAuth::tabScript()?></head>
<body><main>
<?= $crumbs ?>
<nav class="locale-switch" aria-label="<?= $h($t['switch']) ?>"><a href="?lang=en" lang="en">EN</a> · <a href="?lang=ru" lang="ru">RU</a> · <a href="?lang=uk" lang="uk">UA</a></nav>
<h1><?= $h($t['title']) ?></h1>
<p><strong><?= $h($t['draft_notice']) ?></strong> <?= $h($t['impact']) ?> <?= $h($t['precision']) ?></p>
<?php if ($message !== ''): ?><p role="status"><?= $h($message) ?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="error" role="alert"><?= $h($error) ?></p><?php endif; ?>
<?php foreach ($services as $service):
 $id = $service['id']; $row = $drafts[$id] ?? null;
 $title = $service['title_'.$lang] ?? $service['title_ru'] ?? $id;
 $summary = $row ? $t['draft'].' v'.$row['revision'].' · '.$t['margin'].' '.number_format((int)$row['target_margin_bps']/100,2).'%' : $t['missing'];
 $revision = $row['revision'] ?? 0;
 $costValue = $row ? $usd($row['cost_micro_usd']) : '0.000000';
 $priceValue = $row ? $usd($row['price_micro_usd']) : '0.000000';
?>
<section class="panel">
<h2><?= $h($title) ?></h2><p><?= $h($id) ?> · <?= $h($summary) ?></p>
<form method="post">
<input type="hidden" name="csrf" value="<?= $h(Security::csrfToken()) ?>"><input type="hidden" name="lang" value="<?= $h($lang) ?>"><input type="hidden" name="service_id" value="<?= $h($id) ?>"><input type="hidden" name="revision" value="<?= $h($revision) ?>">
<label><?= $h($t['cost']) ?> <input name="cost_usd" inputmode="decimal" required value="<?= $h($costValue) ?>"></label>
<label><?= $h($t['price']) ?> <input name="price_usd" inputmode="decimal" required value="<?= $h($priceValue) ?>"></label>
<button type="submit"><?= $h($t['save']) ?></button>
</form>
</section>
<?php endforeach; ?>
<p><a href="/aivisiory/admin?lang=<?= $h($lang) ?>">← <?= $h($t['back']) ?></a></p>
</main></body></html>
