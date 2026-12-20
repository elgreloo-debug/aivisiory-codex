<?php
declare(strict_types=1);
use AIVisiory\Google\{GoogleProject,GoogleAnalyticsService,ResourceChoice};
use AIVisiory\Infrastructure\Db;
use AIVisiory\Security\Security;
require_once __DIR__.'/GoogleProject.php';
$db=Db::connect();
$tenant=$identity['tenant_id'];
$user=$identity['user_id'];
GoogleProject::authorize($db,$tenant,$user);
[$title,$hint,$submit,$duplicate,$back]=match($lang){
    'ru'=>['Добавить сайт из Google','Разрешите AIVisiory читать данные, затем выберите сайт и ресурс GA4. Домен проекта определится по вашему выбору в Search Console.','Сохранить выбор для проекта','Сайт уже добавлен. Откройте его проект для подключения Google.','К проектам'],
    'uk'=>['Додати сайт із Google','Дозвольте AIVisiory читати дані, потім виберіть сайт і ресурс GA4. Домен проєкту визначить ваш вибір у Search Console.','Зберегти вибір для проєкту','Сайт уже додано. Відкрийте його проєкт для підключення Google.','До проєктів'],
    default=>['Add site from Google','Grant AIVisiory read-only access, then select a site and GA4 property. Your Search Console selection sets the project domain.','Save selection for project','Site already added. Open its project to connect Google.','Projects'],
};
$csrf=Security::csrfToken();
$lists=null;
if($requestMethod==='POST'){
    Security::requireCsrf($_POST['csrf']??null);
    if(isset($_POST['cancel'])){
        unset($_SESSION['google_new_project']);
        header('Location: /aivisiory/dashboard?lang='.$lang,true,303);exit;
    }
}elseif($requestMethod!=='GET'){http_response_code(405);exit;}
try{
    if($requestMethod==='POST'){
        $project=GoogleProject::save($db,$_SESSION,$tenant,$user,$_POST);
        header('Location: /aivisiory/google-resources?project_id='.$project.'&lang='.$lang,true,303);exit;
    }
    if(isset($_SESSION['google_new_project'])){
        [$tokens,$account]=GoogleProject::grant($_SESSION,$tenant,$user);
        $lists=GoogleAnalyticsService::discover($tokens['access_token']);
        unset($tokens);
    }
}catch(Throwable $error){
    $message=($error->getMessage()==='ALREADY_CONNECTED' || $error instanceof PDOException && ($error->errorInfo[1]??0)===1062)
        ?$duplicate:\AIVisiory\Google\GoogleReadFailure::guidance($error->getMessage(),$lang,$failed);
    unset($_SESSION['google_new_project']);
}
header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self' https://accounts.google.com");
?>
<!doctype html><html lang="<?=$e($lang)?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>AIVisiory · <?=$e($title)?></title><link rel="stylesheet" href="/aivisiory/assets/css/dashboard.css">
<main class="shell"><h1><?=$e($title)?></h1><section class="panel">
<?php if($message): ?><p role="alert"><?=$e($message)?></p><?php endif; ?>
<?php if($lists!==null): ?>
<p><?=$e(match($lang){
    'ru'=>'Если у вас уже есть проект для этого сайта, ресурсы будут подключены к нему. Для нового сайта создадим проект.',
    'uk'=>'Якщо у вас є проєкт для цього сайту, ресурси буде підключено до нього. Для нового сайту створимо проєкт.',
    default=>'The resources will be linked to your existing project for this site or a new project if needed.',
})?></p>
<p><?=$e($account['email']??'')?></p>
<form method="post">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<?php foreach($lists as $key=>$items):
$nonce=ResourceChoice::issue($_SESSION,[$tenant,$user,0,0,$key],$items,time()); ?>
<label><?=$e($services[$key])?>
<select required autocomplete="off" name="resources[<?=$key?>]">
<option value="" disabled selected><?=$e($choose)?></option>
<?php foreach($items as $item): ?>
<option value="<?=$e($item['id'])?>"><?=$e($item['name'].' · '.($item['permissionLevel']??$item['id']))?></option>
<?php endforeach; ?>
</select></label>
<input type="hidden" name="choices[<?=$key?>]" value="<?=$e($nonce)?>">
<?php if(!$items): ?><p role="status"><?=$e($noResources.' '.$reconnect)?></p><?php endif; ?>
<?php endforeach; ?>
<button name="action" value="save_pair"<?=(!$lists['GSC']||!$lists['GA4'])?' disabled':''?>><?=$e($submit)?></button>
<button formnovalidate name="cancel" value="1"><?=$e($back)?></button></form>
<?php else: ?><p><?=$e($hint)?></p><?php endif; ?>
<form method="post" action="/aivisiory/google-connect">
<input type="hidden" name="lang" value="<?=$e($lang)?>">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<input type="hidden" name="new_project" value="1">
<button name="source" value="BOTH"><?=$e($connect)?> Google (GSC + GA4)</button></form>
</section></main></html>
