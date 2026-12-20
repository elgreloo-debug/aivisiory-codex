<?php
declare(strict_types=1);
require_once __DIR__."/../src/Dashboard/ProjectRepository.php";
use AIVisiory\Dashboard\ProjectRepository;
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Google/GoogleOAuth.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Google\GoogleOAuth;
Security::headers();header('Cache-Control: no-store');if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){http_response_code(405);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$lang=match($_POST['lang']??$_SESSION['locale']??'en'){'ru'=>'ru','uk','ua'=>'uk',default=>'en'};
try {
    SessionGuard::touch();
    $id=Security::requireIdentity($_SESSION);
    Security::requireCsrf($_POST['csrf']??null);
    if(($_POST['new_project']??'')==='1'){
        require_once __DIR__.'/../src/Google/GoogleProject.php';
        \AIVisiory\Google\GoogleProject::authorize(Db::connect(),$id['tenant_id'],$id['user_id']);
        unset($_SESSION['google_new_project']);
        $url=GoogleOAuth::begin($_SESSION,$id['tenant_id'],$id['user_id'],0,'BOTH',$lang);
        $state=array_key_last($_SESSION['google_oauth_pending']);
        $_SESSION['google_oauth_pending'][$state]['new_project']=true;
        header('Location: '.$url,true,303);
        exit;
    }
    $project=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!$project||!ProjectRepository::activeProject(Db::connect(),$id['tenant_id'],$id['user_id'],$project))throw new RuntimeException('FORBIDDEN');
    $url=isset($_POST['source'])
        ?GoogleOAuth::begin($_SESSION,$id['tenant_id'],$id['user_id'],$project,$_POST['source'],$lang)
        :'/aivisiory/google-resources?project_id='.$project.'&lang='.$lang;
    header('Location: '.$url,true,303);
    exit;
} catch(Throwable $e) {
    error_log('Google connect: '.get_class($e));
    http_response_code(403);
    echo match($lang){
        'ru'=>'Не удалось начать подключение Google. Проверьте настройки и права доступа.',
        'uk'=>'Не вдалося підключити Google. Перевірте налаштування та права доступу.',
        default=>'Cannot connect Google. Check settings and permissions.',
    };
}
