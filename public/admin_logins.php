<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Dashboard\ProjectRepository;
Security::headers();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store');session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
require_once __DIR__.'/../src/Dashboard/DashboardLocalization.php';
use AIVisiory\Dashboard\DashboardLocalization;
use AIVisiory\Navigation\Breadcrumbs;

$lang = DashboardLocalization::locale($_GET['lang'] ?? null);
$copy = match ($lang) {
    'en' => ['Sign-in history','Dashboard','Account operations','Email','Method','Event','Date','Password','Registration','Sign-in','Account linked','Account unlinked','No events found.','Older events','Latest events','Access denied.','Invalid page.','Sign-in history is unavailable.'],
    'uk' => ['Історія входів','Особистий кабінет','Керування акаунтом','Електронна пошта','Спосіб','Подія','Дата','Пароль','Реєстрація','Вхід','Акаунт прив’язано','Акаунт від’єднано','Подій не знайдено.','Старіші події','Останні події','Доступ заборонено.','Некоректна сторінка.','Історія входів недоступна.'],
    default => ['История входов','Личный кабинет','Управление аккаунтом','Электронная почта','Способ','Событие','Дата','Пароль','Регистрация','Вход','Аккаунт привязан','Аккаунт отвязан','Событий не найдено.','Более ранние события','Последние события','Доступ запрещён.','Некорректная страница.','История входов недоступна.'],
};
[$title,$dashboard,$admin,$email,$method,$event,$date,$password,$registered,$login,$linked,$unlinked,$empty,$older,$latest,$denied,$invalid,$unavailable] = $copy;
try {
    $db = SessionGuard::touchAndConnect();
    $id = Security::requireIdentity($_SESSION);
} catch (Throwable $error) {
    http_response_code(403);
    exit($denied);
}
try {
    if (!in_array(ProjectRepository::membershipRole($db,$id['tenant_id'],$id['user_id']),['owner','admin'],true)) {
        http_response_code(403);
        exit($denied);
    }
    $before = $_GET['before'] ?? null;
    if ($before !== null && (!is_string($before) || !preg_match('/^[1-9][0-9]{0,19}$/D',$before)
        || (strlen($before)===20 && strcmp($before,'18446744073709551615')>0))) {
        http_response_code(400);
        exit($invalid);
    }
    $search=$_GET['q']??'';
    $order=$_GET['order']??'desc';
    if(!is_string($search)||!preg_match('//u',$search)||mb_strlen($search)>200||
       preg_match('/[\x00-\x1f]/',$search)||!in_array($order,['asc','desc'],true)){
        http_response_code(400);exit($invalid);
    }
    $search=trim($search);
    $direction=$order==='asc'?'ASC':'DESC';
    // login_events.user_id is a required FK. Page before joining so only 51 events need emails.
    $sql = 'SELECT id,user_id,method,event_type,created_at FROM login_events FORCE INDEX (idx_login_tenant_cursor) WHERE tenant_id=?';
    $args = [$id['tenant_id']];
    if ($search!=='') {
        $sql.=' AND (method=? OR event_type=? OR user_id IN (SELECT id FROM users WHERE LOCATE(?,email)>0))';
        array_push($args,$search,$search,$search);
    }
    if ($before !== null) {
        $sql .= $order==='asc'?' AND id > CAST(? AS UNSIGNED)':' AND id < CAST(? AS UNSIGNED)';
        $args[] = $before;
    }
    $q = $db->prepare('SELECT e.id,u.email,e.method,e.event_type,e.created_at FROM ('
        .$sql." ORDER BY id $direction LIMIT 51) e JOIN users u ON u.id=e.user_id ORDER BY e.id $direction" );
    $q->execute($args);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    $more = count($rows)>50;
    if ($more) array_pop($rows);
} catch (Throwable $error) {
    error_log('Login audit: '.get_class($error));
    http_response_code(503);
    exit($unavailable);
}
$e = static fn(string $value):string => htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$methods = ['password'=>$password,'google'=>'Google'];
$events = compact('registered','login','linked','unlinked');
$url = '/aivisiory/admin-logins?'.$e(http_build_query(['lang'=>$lang,'order'=>$order,'q'=>$search]));
[$find,$sort,$asc,$desc,$next,$reset]=match($lang){
 'ru'=>['Поиск по почте, способу или событию','Сортировка','Сначала старые','Сначала новые','Далее','В начало'],
 'uk'=>['Пошук за поштою, способом або подією','Сортування','Спочатку старі','Спочатку нові','Далі','На початок'],
 default=>['Search email, method or event','Sort','Oldest first','Newest first','Next','First page']
};
if($order==='asc'){$older=$next;$latest=$reset;}
?>
<!doctype html><html lang="<?=$lang?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?></title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head>
<body><main class="shell">
<?=Breadcrumbs::render([Breadcrumbs::home($lang),['label'=>$dashboard,'url'=>'/aivisiory/dashboard?lang='.$lang],['label'=>$admin,'url'=>'/aivisiory/account/admin?lang='.$lang],['label'=>$title]],$lang)?>
<h1 id="history"><?=$title?></h1>
<form method="get">
<input type="hidden" name="lang" value="<?=$lang?>">
<label><?=$find?> <input type="search" name="q" maxlength="200" value="<?=$e($search)?>"></label>
<label><?=$sort?> <select name="order"><option value="desc"><?=$desc?></option><option value="asc" <?=$order==='asc'?'selected':''?>><?=$asc?></option></select></label>
<button type="submit"><?=$find?></button>
</form>
<?php if (!$rows): ?><p><?=$empty?></p><?php else: ?>
<div class="table-scroll" tabindex="0" role="region" aria-labelledby="history">
<table aria-labelledby="history"><thead><tr>
<?php foreach ([$email,$method,$event,$date] as $heading): ?><th scope="col"><?=$heading?></th><?php endforeach ?>
</tr></thead><tbody>
<?php foreach ($rows as $row): ?>
<tr><td><?=$e($row['email'])?></td><td><?=$methods[$row['method']] ?? '—'?></td><td><?=$events[$row['event_type']] ?? '—'?></td><td><?=$e($row['created_at'])?></td></tr>
<?php endforeach ?>
</tbody></table></div>
<?php endif ?>
<?php if ($before !== null): ?><p><a href="<?=$url?>"><?=$latest?></a></p><?php endif ?>
<?php if ($more): ?><p><a href="<?=$url?>&amp;before=<?=$e((string)$rows[49]['id'])?>"><?=$older?></a></p><?php endif ?>
</main></body></html>
