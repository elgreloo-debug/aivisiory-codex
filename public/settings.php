<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Db.php';

use AIVisiory\Infrastructure\Db;
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;

Security::headers();
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'));
$localeText = [
    'en'=>['title'=>'Account settings','intro'=>'Choose the language used by your account.','language'=>'Interface language','save'=>'Save settings','saved'=>'Settings saved.','back'=>'Back to dashboard','csrf'=>'This request could not be completed.'],
    'ru'=>['title'=>'Настройки аккаунта','intro'=>'Выберите язык интерфейса аккаунта.','language'=>'Язык интерфейса','save'=>'Сохранить настройки','saved'=>'Настройки сохранены.','back'=>'В личный кабинет','csrf'=>'Не удалось выполнить запрос.'],
    'uk'=>['title'=>'Налаштування облікового запису','intro'=>'Виберіть мову інтерфейсу облікового запису.','language'=>'Мова інтерфейсу','save'=>'Зберегти налаштування','saved'=>'Налаштування збережено.','back'=>'До кабінету','csrf'=>'Не вдалося виконати запит.'],
];
$requested = $_POST['locale'] ?? $_GET['lang'] ?? $_SESSION['locale'] ?? 'en';
if ($requested === 'ua') $requested = 'uk';
$errorLocale = is_string($requested) && isset($localeText[$requested]) ? $requested : ($_SESSION['locale'] ?? 'en');
$errors = match ($errorLocale) {
    'ru' => ['Недопустимый язык.', 'Войдите, чтобы открыть настройки.', 'Запрос отклонён.', 'Настройки временно недоступны.'],
    'uk', 'ua' => ['Неприпустима мова.', 'Увійдіть, щоб відкрити налаштування.', 'Запит відхилено.', 'Налаштування тимчасово недоступні.'],
    default => ['Invalid language.', 'Sign in required.', 'Request rejected.', 'Settings unavailable.'],
};
try {
    SessionGuard::touch();
    $identity = Security::requireIdentity($_SESSION);
    $db = Db::connect();
    if (!is_string($requested) || !isset($localeText[$requested])) throw new InvalidArgumentException('INVALID_LOCALE');
    $message = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        Security::requireCsrf($_POST['csrf'] ?? null);
        $q = $db->prepare('INSERT INTO user_preferences(user_id,locale) VALUES(?,?) ON DUPLICATE KEY UPDATE locale=VALUES(locale)');
        $q->execute([$identity['user_id'], $requested]);
        $_SESSION['locale'] = $requested;
        $message = $localeText[$requested]['saved'];
    } elseif (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        http_response_code(405); header('Allow: GET, POST'); exit;
    }
    if ($message === '') {
        $q = $db->prepare('SELECT locale FROM user_preferences WHERE user_id=?');
        $q->execute([$identity['user_id']]);
        $stored = $q->fetchColumn();
        if (is_string($stored) && isset($localeText[$stored])) $requested = $stored;
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422); exit($errors[0]);
} catch (Throwable $e) {
    $code = Security::errorCode($e);
    http_response_code($code === 500 ? 503 : $code);
    exit($errors[match ($code) {401=>1, 403=>2, default=>3}]);
}
$t = $localeText[$requested];
$e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$csrf = Security::csrfToken();
?><!doctype html><html lang="<?=$e($requested)?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=$e($t['title'])?> | AIVisiory</title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script></head><body><main class="shell"><p><a href="/aivisiory/dashboard?lang=<?=$e($requested)?>">← <?=$e($t['back'])?></a></p><h1><?=$e($t['title'])?></h1><p><?=$e($t['intro'])?></p><?php if($message!==''):?><p role="status"><?=$e($message)?></p><?php endif;?><form method="post" action="/aivisiory/dashboard/settings"><input type="hidden" name="csrf" value="<?=$e($csrf)?>"><label for="locale"><?=$e($t['language'])?></label><select id="locale" name="locale" required><option value="en"<?=$requested==='en'?' selected':''?>>English</option><option value="ru"<?=$requested==='ru'?' selected':''?>>Русский</option><option value="uk"<?=$requested==='uk'?' selected':''?>>Українська</option></select><button type="submit"><?=$e($t['save'])?></button></form></main></body></html>
