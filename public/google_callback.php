<?php
declare(strict_types=1);
require_once __DIR__."/../src/Dashboard/ProjectRepository.php";
use AIVisiory\Dashboard\ProjectRepository;
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Google/GoogleOAuth.php';require_once __DIR__.'/../src/Google/GoogleConnections.php';
use AIVisiory\Security\Security;use AIVisiory\Security\SessionGuard;use AIVisiory\Infrastructure\Db;use AIVisiory\Google\GoogleOAuth;use AIVisiory\Google\GoogleConnections;
Security::headers();header('Cache-Control: no-store');if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(405);exit;}
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
$lang=$_SESSION['locale']??'en';
try {
    SessionGuard::touch();
    $id=Security::requireIdentity($_SESSION);
    $state=$_GET['state']??'';
    if(!is_string($state)||!preg_match('/^[a-f0-9]{64}$/D',$state))throw new RuntimeException('OAUTH_STATE_INVALID');
    $pending=GoogleOAuth::consume($_SESSION,$state,$id['tenant_id'],$id['user_id']);
    $lang=$pending['lang']??'en';
    if(isset($_GET['error']))throw new RuntimeException('OAUTH_DENIED');
    $code=$_GET['code']??null;
    if(!is_string($code)||strlen($code)>4096||$code==='')throw new RuntimeException('OAUTH_CODE_INVALID');
    $db=Db::connect();
    $new=($pending['new_project']??false) && $pending['project']===0;
    if($new){
        require_once __DIR__.'/../src/Google/GoogleProject.php';
        \AIVisiory\Google\GoogleProject::authorize($db,$id['tenant_id'],$id['user_id']);
    }elseif(!ProjectRepository::activeProject($db,$id['tenant_id'],$id['user_id'],$pending['project']))throw new RuntimeException('FORBIDDEN');
    $tokens=GoogleOAuth::exchange($code,$pending['verifier']);
    GoogleOAuth::validateTokens($tokens,$pending['source']);
    $googleIdentity=GoogleOAuth::identity($tokens['access_token']);
    if($new){
        \AIVisiory\Google\GoogleProject::stage($_SESSION,$id['tenant_id'],$id['user_id'],$tokens,$googleIdentity);
        header('Location: /aivisiory/google-resources?new_project=1&lang='.rawurlencode($lang),true,303);
        exit;
    }
    $connection=GoogleConnections::save($db,$id['tenant_id'],$id['user_id'],$pending['project'],$tokens,$googleIdentity,$pending['source']);
    $choiceKey=bin2hex(random_bytes(16));
    $_SESSION['google_discovery'][$pending['source']]=[
        'key'=>$choiceKey,'connection'=>$connection,'project'=>$pending['project'],
        'tenant'=>$id['tenant_id'],'user'=>$id['user_id'],'expires'=>time()+120,
    ];
    header('Location: /aivisiory/google-resources?project_id='.$pending['project'].'&lang='.rawurlencode($lang).'&discover='.$choiceKey.'#resources',true,303);
    exit;
} catch(Throwable $e) {
    error_log('Google callback: '.get_class($e));
    http_response_code(403);
    $msg=\AIVisiory\Google\GoogleReadFailure::guidance($e->getMessage(),$lang,'');
    if(isset($pending) && !empty($pending['new_project'])){
        $msg=$msg?:match($lang){
            'ru'=>'Google не подключён. Разрешите чтение данных обоих сервисов.',
            'uk'=>'Google не підключено. Дозвольте читання даних обох сервісів.',
            default=>'Google was not connected. Allow read access to both services.',
        };
        echo '<meta charset="utf-8"><p>'.htmlspecialchars($msg,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p><a href="/aivisiory/google-resources?new_project=1&amp;lang='.rawurlencode($lang).'">AIVisiory · GSC + GA4</a>';
        exit;
    }
    if($msg!==''){echo htmlspecialchars($msg,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');exit;}
    echo match($lang){
        'ru'=>'Google не подключён. Повторите попытку из личного кабинета.',
        'uk','ua'=>'Google не підключено. Повторіть спробу з кабінету.',
        default=>'Google was not connected. Try again from the dashboard.',
    };
}
