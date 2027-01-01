<?php
declare(strict_types=1);

use AIVisiory\Notifications\NotificationStore;
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
use AIVisiory\Ui\Grid;

require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
require_once __DIR__.'/../src/Notifications/NotificationStore.php';
require_once __DIR__.'/../src/Ui/Grid.php';

Security::headers();
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');
$method=$_SERVER['REQUEST_METHOD']??'';
if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$copy=[
    'en'=>[
        'title'=>'Notifications','intro'=>'Find saved reports and replies from support. These updates appear only in your account.',
        'empty'=>'No notifications yet.','unread'=>'Unread','read'=>'Read','mark'=>'Mark as read',
        'report'=>'Analysis report ready','support'=>'Support replied','open'=>'Open','back'=>'Dashboard',
        'event'=>'Event','number'=>'Report or ticket','date'=>'Date (UTC)','state'=>'Status','actions'=>'Actions',
        'search'=>'Event or ID','only'=>'Show unread','all'=>'Show all','caught_up'=>'No unread notifications.',
        'invalid'=>'Invalid notification request.','signin'=>'Sign in required.','denied'=>'Request rejected.',
        'unavailable'=>'Notifications unavailable.',
    ],
    'ru'=>[
        'title'=>'Уведомления','intro'=>'Здесь вы найдёте сохранённые отчёты и ответы поддержки. Уведомления приходят только в личный кабинет.',
        'empty'=>'Уведомлений пока нет.','unread'=>'Непрочитано','read'=>'Прочитано','mark'=>'Отметить прочитанным',
        'report'=>'Отчёт анализа готов','support'=>'Ответ поддержки','open'=>'Открыть','back'=>'Личный кабинет',
        'event'=>'Событие','number'=>'Номер отчёта или обращения','date'=>'Дата (UTC)','state'=>'Статус','actions'=>'Действия',
        'search'=>'Событие или №','only'=>'Только непрочитанные','all'=>'Показать все',
        'caught_up'=>'Нет непрочитанных уведомлений.','invalid'=>'Некорректный запрос уведомлений.',
        'signin'=>'Войдите, чтобы открыть уведомления.','denied'=>'Запрос отклонён.','unavailable'=>'Уведомления временно недоступны.',
    ],
    'uk'=>[
        'title'=>'Сповіщення','intro'=>'Тут ви знайдете збережені звіти й відповіді підтримки. Сповіщення надходять лише до кабінету.',
        'empty'=>'Сповіщень поки немає.','unread'=>'Не прочитано','read'=>'Прочитано','mark'=>'Позначити прочитаним',
        'report'=>'Звіт аналізу готовий','support'=>'Відповідь підтримки','open'=>'Відкрити','back'=>'Кабінет',
        'event'=>'Подія','number'=>'Номер звіту чи звернення','date'=>'Дата (UTC)','state'=>'Статус','actions'=>'Дії',
        'search'=>'Подія або №','only'=>'Лише непрочитані','all'=>'Показати всі',
        'caught_up'=>'Немає непрочитаних сповіщень.','invalid'=>'Некоректний запит сповіщень.',
        'signin'=>'Увійдіть, щоб відкрити сповіщення.','denied'=>'Запит відхилено.','unavailable'=>'Сповіщення тимчасово недоступні.',
    ],
];
$requested=$_POST['lang']??$_GET['lang']??$_SESSION['locale']??'en';
if($requested==='ua')$requested='uk';
$validLang=is_string($requested)&&isset($copy[$requested]);
$lang=$validLang?$requested:'en';
$t=$copy[$lang];
$e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$path='/aivisiory/dashboard/notifications';
try{
    $db=SessionGuard::touchAndConnect();
    $identity=Security::requireIdentity($_SESSION);
    $tenant=$identity['tenant_id'];
    $user=$identity['user_id'];
    if(!$validLang)throw new InvalidArgumentException('INVALID_LOCALE');
    if($method==='POST')Security::requireCsrf($_POST['csrf']??null);
    $csrf=Security::csrfToken();
    session_write_close();

    $columns=array_intersect_key($t,array_flip(['event','number','date','state']));
    $grid=Grid::live($_GET+['notice_sort'=>'date'],$lang,20,$columns,'notice');
    $state=$_GET['notice_state']??'all';
    $snapshot=isset($_GET['notice_snapshot'])
        ?filter_var($_GET['notice_snapshot'],FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]):null;
    if($grid->blocks!==1||!in_array($state,['all','unread'],true)||$snapshot===false)
        throw new InvalidArgumentException('INVALID_FILTER');
    $only=$state==='unread';
    $base=['lang'=>$lang,'notice_state'=>$state];
    // Carry only validated display options across the POST/redirect. Never put a CSRF token in the URL.
    $context=static fn(Grid $g):array=>['notice_q'=>$g->search,'notice_sort'=>$g->sort,
        'notice_dir'=>strtolower($g->direction),'notice_page'=>$g->page];
    if($method==='POST'){
        $id=filter_var($_POST['notification_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($grid->fragment||($_POST['action']??'')!=='read'||!$id)throw new InvalidArgumentException('INVALID_ACTION');
        NotificationStore::markRead($db,$tenant,$user,$id);
        if($snapshot!==null)$base['notice_snapshot']=$snapshot;
        header('Location: '.$path.'?'.http_build_query($base+$context($grid)).'#notice_rows',true,303);
        exit;
    }

    $data=NotificationStore::inbox($db,$tenant,$user,$grid,$t,$only,$snapshot);
    if(!$grid->fragment&&$grid->page>1&&$grid->offset>=$data['total']){
        // Reading the last unread item can remove a complete page from the active filter.
        $page=max(1,(int)ceil($data['total']/$grid->limit));
        $grid=Grid::live(['notice_page'=>$page]+$context($grid),$lang,20,$columns,'notice');
        $data=NotificationStore::inbox($db,$tenant,$user,$grid,$t,$only,$data['snapshot']);
    }
    $base['notice_snapshot']=$data['snapshot'];
    $action=$e($path.'?'.http_build_query($base+$context($grid)));
    $rows='';
    foreach($data['items'] as $item){
        $support=$item['event_type']==='support_reply';
        $label=$t[$support?'support':'report'];
        $number=(int)$item['resource_id'];
        $id=(int)$item['id'];
        $href=$support?'/aivisiory/dashboard/support?ticket_id='.$number.'&lang='.$lang
            :'/aivisiory/dashboard/pages/'.$number.'?lang='.$lang;
        $isUnread=$item['read_at']===null;
        $rows.='<tr data-row-id="'.$id.'"><td>'.$e($label).'</td><td>#'.$number.'</td><td>'.$e($item['created_at'])
            .'</td><td><span class="'.($isUnread?'notice-unread':'notice-read').'">'.$e($t[$isUnread?'unread':'read'])
            .'</span></td><td><div class="notice-actions"><a href="'.$e($href).'" aria-label="'
            .$e($t['open'].' · '.$label.' #'.$number).'">'.$e($t['open']).'</a>';
        if($isUnread){
            $rows.='<form method="post" action="'.$action.'"><input type="hidden" name="csrf" value="'.$e($csrf).'">'
                .'<input type="hidden" name="action" value="read"><input type="hidden" name="lang" value="'.$lang.'">'
                .'<input type="hidden" name="notification_id" value="'.$id.'"><button type="submit" aria-label="'
                .$e($t['mark'].' · '.$label.' #'.$number).'">'.$e($t['mark']).'</button></form>';
        }
        $rows.='</div></td></tr>';
    }
    $table=$grid->liveTable($base,$data['total'],$t['title'],$columns+['actions'=>$t['actions']],$rows,
        $t[$only?'caught_up':'empty'],$t['search']);
    if($grid->fragment){echo $table;exit;}
    $unread=NotificationStore::unreadCount($db,$tenant,$user);
    $toggle=$path.'?'.http_build_query(['lang'=>$lang,'notice_state'=>$only?'all':'unread']).'#notice_rows';
}catch(InvalidArgumentException){
    http_response_code(422);exit($t['invalid']);
}catch(Throwable $error){
    $code=Security::errorCode($error);
    http_response_code($code===500?503:$code);
    exit($t[match($code){401=>'signin',403=>'denied',default=>'unavailable'}]);
}
?>
<!doctype html>
<html lang="<?=$lang?>"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?=$e($t['title'])?> | AIVisiory</title>
<link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css">
<link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg">
<link rel="stylesheet" href="/aivisiory/assets/css/vision.css">
<link rel="stylesheet" href="/aivisiory/assets/css/notifications.css">
<script defer src="/aivisiory/assets/js/vision.js"></script>
</head>
<body><main class="shell">
<p><a href="/aivisiory/dashboard?lang=<?=$lang?>">← <?=$e($t['back'])?></a></p>
<h1><?=$e($t['title'])?></h1>
<p><?=$e($t['intro'])?></p>
<section class="panel" aria-label="<?=$e($t['title'])?>">
<p class="notice-filter"><?=$e($t['unread'])?>: <strong><?=$unread?></strong>
<a href="<?=$e($toggle)?>"><?=$e($t[$only?'all':'only'])?></a></p>
<?=$table?>
</section>
</main></body></html>
