<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Google/GoogleSignIn.php';

use AIVisiory\Navigation\Breadcrumbs;
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Infrastructure\Db;

Security::headers();
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=UTF-8');
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (session_status() !== PHP_SESSION_ACTIVE) session_start(Security::sessionOptions($secure));

$copy = [
    'en' => [
        'home'=>'Home','dashboard'=>'Dashboard','title'=>'Account security','google'=>'Google sign-in','linked'=>'Connected','unlinked'=>'Not connected',
        'disabled'=>'Google OAuth and account linking are paused until separately approved. Password sign-in remains available.',
        'password'=>'Confirm your current password','unlink'=>'Unlink Google sign-in','no_password'=>'Set a password before unlinking Google to keep access to your account.',
        'scope'=>'Google sign-in is for your account only.','language'=>'Language',
    ],
    'ru' => [
        'home'=>'Главная','dashboard'=>'Личный кабинет','title'=>'Безопасность аккаунта','google'=>'Вход через Google','linked'=>'Подключён','unlinked'=>'Не подключён',
        'disabled'=>'Google OAuth и привязка аккаунта приостановлены до отдельного согласования. Вход по паролю доступен.',
        'password'=>'Подтвердите текущий пароль','unlink'=>'Отключить вход через Google','no_password'=>'Сначала установите пароль, чтобы отключение Google не лишило вас доступа к аккаунту.',
        'scope'=>'Вход через Google используется только для доступа к аккаунту.','language'=>'Язык',
    ],
    'uk' => [
        'home'=>'Головна','dashboard'=>'Кабінет','title'=>'Безпека облікового запису','google'=>'Вхід через Google','linked'=>'Підключено','unlinked'=>'Не підключено',
        'disabled'=>'Google OAuth і прив’язку облікового запису призупинено до окремого погодження. Вхід за паролем доступний.',
        'password'=>'Підтвердьте поточний пароль','unlink'=>'Від’єднати вхід через Google','no_password'=>'Спочатку встановіть пароль, щоб від’єднання Google не позбавило вас доступу до облікового запису.',
        'scope'=>'Вхід через Google використовується лише для доступу до облікового запису.','language'=>'Мова',
    ],
];
$lang = $_GET['lang'] ?? $_SESSION['locale'] ?? 'en';
if ($lang === 'ua') $lang = 'uk';
if (!is_string($lang) || !isset($copy[$lang])) $lang = 'en';
$t = $copy[$lang];
try {
    SessionGuard::touch();
    $identity = SessionGuard::validate($_SESSION, time());
    $db = Db::connect();
    $q = $db->prepare('SELECT gi.google_sub IS NOT NULL AS linked,u.password_hash IS NOT NULL AS has_password FROM users u LEFT JOIN google_login_identities gi ON gi.user_id=u.id WHERE u.id=:u');
    $q->execute(['u'=>$identity['user_id']]);
    $account = $q->fetch(PDO::FETCH_ASSOC);
    if (!$account) throw new RuntimeException('FORBIDDEN');
    $csrf = Security::csrfToken();
    $canLink = \AIVisiory\Google\GoogleSignIn::available();
} catch (Throwable $e) {
    http_response_code(401);
    exit($lang === 'en' ? 'Sign in required' : ($lang === 'uk' ? 'Потрібен вхід' : 'Требуется вход'));
}
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?><!doctype html><html lang="<?=$e($lang)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>AIVisiory — <?=$e($t['title'])?></title><link rel="stylesheet" href="/aivisiory/assets/css/page-account_security.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head><body><main class="card">
<?=Breadcrumbs::render([['label'=>$t['home'],'url'=>'/aivisiory/'.($lang==='uk'?'ua':$lang).'/'],['label'=>$t['dashboard'],'url'=>'/aivisiory/dashboard?lang='.$lang],['label'=>$t['title']]])?>
<nav class="locale-switch" aria-label="<?=$e($t['language'])?>"><a href="?lang=en" lang="en">EN</a> · <a href="?lang=ru" lang="ru">RU</a> · <a href="?lang=uk" lang="uk">UA</a></nav>
<p><a href="/aivisiory/dashboard?lang=<?=$e($lang)?>">← <?=$e($t['dashboard'])?></a></p><h1><?=$e($t['title'])?></h1><p class="page-purpose"><?=match($lang){'ru'=>'Проверьте способы входа и привязку Google, чтобы сохранить доступ к кабинету.','uk'=>'Перевірте способи входу й підключення Google, щоб зберегти доступ до кабінету.',default=>'Review your sign-in methods and Google connection to keep access to your account.'}?></p>
<section class="panel"><h2><?=$e($t['google'])?>: <?=$e(!empty($account['linked']) ? $t['linked'] : $t['unlinked'])?></h2>
<?php if (empty($account['linked'])): ?>
<?php if($canLink && !empty($account['has_password'])): ?>
<form method="post" action="/aivisiory/google-link-start">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<label><?=$e($t['password'])?><input type="password" name="password" autocomplete="current-password" required maxlength="1024"></label>
<button type="submit"><?=match($lang){'ru'=>'Привязать Google','uk'=>'Пов’язати Google',default=>'Link Google'}?></button>
</form>
<?php else: ?><p class="notice"><?=$e($t['disabled'])?></p><?php endif; ?>
<?php elseif (!empty($account['has_password'])): ?><?php if(!$canLink):?><p><?=$e($t['disabled'])?></p><?php endif?><form method="post" action="/aivisiory/google-unlink"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><input type="hidden" name="lang" value="<?=$e($lang)?>"><label><?=$e($t['password'])?><input type="password" name="password" autocomplete="current-password" required></label><button type="submit"><?=$e($t['unlink'])?></button></form>
<?php else: ?><p class="notice"><?=$e($t['no_password'])?></p><?php endif; ?>
<p><?=$e($t['scope'])?></p></section></main></body></html>
