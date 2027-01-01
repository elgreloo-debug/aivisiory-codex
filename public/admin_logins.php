<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Navigation/Breadcrumbs.php';require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Dashboard/ProjectRepository.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Dashboard\ProjectRepository;
require_once __DIR__.'/../src/Ui/Grid.php';
use AIVisiory\Ui\Grid;
Security::headers();
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){header('Allow: GET');http_response_code(405);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
require_once __DIR__.'/../src/Dashboard/DashboardLocalization.php';
use AIVisiory\Dashboard\DashboardLocalization;
use AIVisiory\Navigation\Breadcrumbs;

$lang = DashboardLocalization::locale($_GET['lang'] ?? null);
$copy = match ($lang) {
    'en' => ['Sign-in history','Dashboard','Account operations','Email','Method','Event','Date','Password','Registration','Sign-in','Account linked','Account unlinked','No events found.','Latest events','Access denied.','Invalid page.','Sign-in history is unavailable.'],
    'uk' => ['Історія входів','Особистий кабінет','Керування акаунтом','Електронна пошта','Спосіб','Подія','Дата','Пароль','Реєстрація','Вхід','Акаунт прив’язано','Акаунт від’єднано','Подій не знайдено.','Останні події','Доступ заборонено.','Некоректна сторінка.','Історія входів недоступна.'],
    default => ['История входов','Личный кабинет','Управление аккаунтом','Электронная почта','Способ','Событие','Дата','Пароль','Регистрация','Вход','Аккаунт привязан','Аккаунт отвязан','Событий не найдено.','Последние события','Доступ запрещён.','Некорректная страница.','История входов недоступна.'],
};
[$title,$dashboard,$admin,$email,$method,$event,$date,$password,$registered,$login,$linked,$unlinked,$empty,$latest,$denied,$invalid,$unavailable] = $copy;
try {
    $db = SessionGuard::touchAndConnect();
    $id = Security::requireIdentity($_SESSION);
    session_write_close();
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
    $e=static fn(string $value):string=>htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $methods=['password'=>$password,'google'=>'Google'];
    $events=compact('registered','login','linked','unlinked');
    $headings=compact('email','method','event','date');
    $find=match($lang){
        'ru'=>'Почта, способ, событие или дата',
        'uk'=>'Пошта, спосіб, подія або дата',
        default=>'Email, method, event or date'
    };

    // Links from the original history used q, order and an exclusive event ID cursor.
    $legacy=$_GET['q']??'';
    $order=$_GET['order']??'desc';
    if(!is_string($legacy)||!mb_check_encoding($legacy,'UTF-8')||mb_strlen($legacy,'UTF-8')>200||
        preg_match('/\p{Cc}/u',$legacy)||!in_array($order,['asc','desc'],true)){
        throw new InvalidArgumentException('INVALID_FILTER');
    }
    $legacy=trim($legacy);
    $base=['lang'=>$lang];
    if($before!==null)$base+=['before'=>$before,'order'=>$order];
    // The original GET accepted longer email addresses than the shared live search.
    $longLegacy=!isset($_GET['login_q'])&&mb_strlen($legacy,'UTF-8')>100;
    if($longLegacy)$base['q']=$legacy;
    $query=$_GET+['login_q'=>$longLegacy?'':$legacy,'login_dir'=>$order];
    $columns=['date'=>$date]+$headings;
    $grid=Grid::live($query,$lang,50,$columns,'login');
    $methodLabel=Grid::eventLabels($db,'e.method',$methods);
    $eventLabel=Grid::eventLabels($db,'e.event_type',$events);
    $fields=['email'=>'u.email','method'=>$methodLabel,'event'=>$eventLabel,'date'=>'e.created_at'];
    $where=' WHERE e.tenant_id=?';
    $args=[$id['tenant_id']];
    if($before!==null){
        $where.=$order==='asc'?' AND e.id>CAST(? AS UNSIGNED)':' AND e.id<CAST(? AS UNSIGNED)';
        $args[]=$before;
    }
    if($longLegacy){
        $where.=' AND LOCATE(?,u.email)>0';
        $args[]=$legacy;
    }else{
        // Localized names are searchable, as are the event codes in existing links.
        $where.=$grid->filter([...array_values($fields),'e.method','e.event_type'],$args);
    }
    $searching=$longLegacy||$grid->search!=='';
    $eventsFrom=' FROM login_events e';
    $join=' JOIN users u ON u.id=e.user_id';
    $count=$db->prepare('SELECT COUNT(*)'.$eventsFrom.($searching?$join:'').$where);
    $count->execute($args);
    $total=(int)$count->fetchColumn();
    if(!$grid->fragment&&$grid->page>1&&$grid->offset>=$total){
        $grid=Grid::live(['login_page'=>1]+$query,$lang,50,$columns,'login');
    }
    $sort=$grid->order($fields,'e.id '.$grid->direction);
    $window=' ORDER BY '.$sort.' LIMIT '.$grid->limit.' OFFSET '.$grid->offset;
    $select='SELECT e.id,u.email,e.method,e.event_type,e.created_at';
    if(!$searching&&$grid->sort!=='email'){
        // Resolve email addresses only after paging the scoped events.
        $sql=$select.' FROM (SELECT e.id,e.user_id,e.method,e.event_type,e.created_at'
            .$eventsFrom.$where.$window.') e'.$join.' ORDER BY '.$sort;
    }else{
        $sql=$select.$eventsFrom.$join.$where.$window;
    }
    $statement=$db->prepare($sql);
    $statement->execute($args);
    $rows='';
    while($row=$statement->fetch(PDO::FETCH_ASSOC)){
        $rows.='<tr data-row-id="'.$e((string)$row['id']).'"><td>'.$e($row['email']).'</td><td>'
            .$e($methods[$row['method']]??'—').'</td><td>'.$e($events[$row['event_type']]??'—')
            .'</td><td>'.$e($row['created_at']).'</td></tr>';
    }
    $notice='';
    if($before!==null||$longLegacy){
        $notice='<p>'.($longLegacy?$e($legacy).' · ':'').'<a href="?lang='.$lang.'">'.$latest.'</a></p>';
    }
    $table=$grid->liveTable($base,$total,$title,$headings,$rows,$empty,$find,$notice);
    if($grid->fragment){echo $table;exit;}
} catch (InvalidArgumentException) {
    http_response_code(400);
    exit($invalid);
} catch (Throwable $error) {
    error_log('Login audit: '.get_class($error));
    http_response_code(503);
    exit($unavailable);
}
?>
<!doctype html><html lang="<?=$lang?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=$title?></title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css"><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head>
<body><main class="shell">
<?=Breadcrumbs::render([Breadcrumbs::home($lang),['label'=>$dashboard,'url'=>'/aivisiory/dashboard?lang='.$lang],['label'=>$admin,'url'=>'/aivisiory/account/admin?lang='.$lang],['label'=>$title]],$lang)?>
<h1 id="history"><?=$title?></h1>
<?=$table?>
</main></body></html>
