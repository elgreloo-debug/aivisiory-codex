<?php
declare(strict_types=1);
// Only a loopback PHP development-server router. No database, writes or payment operations.
if(PHP_SAPI!=='cli-server'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'
    ||($_SERVER['HTTP_HOST']??'')!=='localhost:8787'||($_SERVER['SERVER_PORT']??'')!=8787){
    http_response_code(403);exit;
}
ini_set('display_errors','0');
ini_set('zend.exception_ignore_args','1');
header('Cache-Control: no-store');
header('Referrer-Policy: strict-origin');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
$route=$_SERVER['REQUEST_URI'];
$method=$_SERVER['REQUEST_METHOD'];
// Optional Google-only check. The JSON path comes from the operator, never from HTTP.
$clientFile=(string)getenv('AIVISIORY_LOCAL_GOOGLE_JSON');
$loginClient='';$loginStatus='';
if($clientFile!==''){
    $callback='/aivisiory/public/google_login_callback.php';
    $origin='http://localhost:8787';
    $path=explode('?',$route,2)[0];
    if(!in_array($path,['/','/google','/google/start',$callback],true)){http_response_code(404);exit;}
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
    if($path===$callback)header('Referrer-Policy: no-referrer');
    try{
        require_once __DIR__.'/../src/Google/GoogleSignIn.php';
        if($clientFile===':env:'){
            $web=['client_id'=>getenv('AIVISIORY_GOOGLE_CLIENT_ID'),'client_secret'=>getenv('AIVISIORY_GOOGLE_CLIENT_SECRET')];
        }else{
            $file=realpath($clientFile);
            if(!$file||!is_file($file)||!is_readable($file)||is_link($clientFile)||
               str_starts_with($file,dirname(__DIR__).DIRECTORY_SEPARATOR))throw new RuntimeException();
            $raw=file_get_contents($file,false,null,0,65537);
            if(!is_string($raw)||strlen($raw)>65536)throw new RuntimeException();
            $web=json_decode($raw,true,12,JSON_THROW_ON_ERROR)['web']??null;
        }
        $loginClient=$web['client_id']??'';
        $secret=$web['client_secret']??'';
        if(!is_string($loginClient)||!preg_match('/^\d+-[a-z0-9-]+\.apps\.googleusercontent\.com$/D',$loginClient)
           ||!is_string($secret)||!preg_match('/^[A-Za-z0-9_.-]{8,512}$/D',$secret))throw new RuntimeException();
        $redirect=$origin.$callback;
        $redirectReady=$clientFile===':env:'||in_array($redirect,$web['redirect_uris']??[],true);
        $originReady=$clientFile===':env:'||in_array($origin,$web['javascript_origins']??[],true);
        unset($raw,$web);
    }catch(Throwable){
        http_response_code(400);
        exit('Проверьте Client ID и Client Secret или выберите JSON веб-клиента Google вне папки программы.');
    }
    session_name('AIVLocalGoogleCheck');
    session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Lax','use_only_cookies'=>true,'use_strict_mode'=>true]);
    if($path==='/google/start'||$path===$callback){
        if(!$redirectReady){http_response_code(409);exit;}
        if($path==='/google/start'&&($method!=='POST'||($_SERVER['HTTP_ORIGIN']??'')!==$origin||
           !isset($_SESSION['local_csrf'])||!is_string($_POST['csrf']??null)||
           !hash_equals($_SESSION['local_csrf'],$_POST['csrf']))){http_response_code(403);exit;}
        if($path===$callback&&$method!=='GET'){http_response_code(405);exit;}
        putenv('AIVISIORY_GOOGLE_CLIENT_ID='.$loginClient);
        putenv('AIVISIORY_GOOGLE_CLIENT_SECRET='.$secret);
        putenv('AIVISIORY_GOOGLE_LOGIN_REDIRECT_URI='.$redirect);
        putenv('AIVISIORY_GOOGLE_SIGNIN_APPROVED=YES');
        try{
            if($path==='/google/start'){
                unset($_SESSION['local_csrf']);
                session_regenerate_id(true);
                $_SESSION['local_client']=$loginClient;
                $location=\AIVisiory\Google\GoogleSignIn::begin($_SESSION);
                header('Location: '.$location,true,303);exit;
            }
            $verifier=\AIVisiory\Google\GoogleSignIn::consume($_SESSION,is_string($_GET['state']??null)?$_GET['state']:'');
            $code=$_GET['code']??null;
            if(($_SESSION['local_client']??null)!==$loginClient||isset($_GET['error'])||!is_string($code)||
               strlen($code)<8||strlen($code)>4096)throw new RuntimeException();
            $tokens=\AIVisiory\Google\GoogleSignIn::exchange($code,$verifier);
            $profile=\AIVisiory\Google\GoogleOAuth::request(\AIVisiory\Google\GoogleOAuth::USERINFO,null,\AIVisiory\Google\GoogleOAuth::bearer($tokens));
            \AIVisiory\Google\GoogleSignIn::verifiedProfile($profile);
            $_SESSION['local_result']=true;
        }catch(Throwable){$_SESSION['local_result']=false;}
        header('Location: /google',true,303);exit;
    }
    unset($secret);
    $loginStatus=isset($_SESSION['local_result'])?($_SESSION['local_result']?'Профиль Google подтверждён.':'Вход не подтверждён. Проверьте согласие, настройки OAuth и доступ к Google.'):'';
    unset($_SESSION['local_result']);
    $csrf=$_SESSION['local_csrf']=bin2hex(random_bytes(32));
    session_write_close();
    $route='/google';
}
if(!in_array($route,['/','/google','/verify'],true)){http_response_code(404);exit;}
$google=$route==='/google';
$nonce=base64_encode(random_bytes(20));
$policy="default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'; style-src 'unsafe-inline'; script-src 'nonce-$nonce'";
$policy.=$google?" https://accounts.google.com; frame-src https://accounts.google.com; connect-src https://accounts.google.com https://www.googleapis.com https://analyticsadmin.googleapis.com https://merchantapi.googleapis.com https://openidconnect.googleapis.com":"; connect-src 'self'";
if($clientFile!=='')$policy=str_replace("form-action 'none'","form-action 'self' https://accounts.google.com",$policy);
header('Content-Security-Policy: '.$policy);
if($route==='/verify'){
    if($method!=='POST'||($_SERVER['HTTP_ORIGIN']??'')!=='http://localhost:8787'
        ||($_SERVER['CONTENT_TYPE']??'')!=='application/json'||($_SERVER['CONTENT_LENGTH']??0)>4096){
        http_response_code(403);exit;
    }
    header('Content-Type: application/json');
    try{
        $input=json_decode(file_get_contents('php://input',false,null,0,4097),true,4,JSON_THROW_ON_ERROR);
        $env=['AIVISIORY_ENV'=>'test','AIVISIORY_DISPOSABLE_DB'=>'YES'];
        foreach(['SystemRoot','WINDIR','PATH','PHPRC','PHP_INI_SCAN_DIR','LD_LIBRARY_PATH','SSL_CERT_FILE','CURL_CA_BUNDLE'] as $k){
            if(getenv($k)!==false)$env[$k]=getenv($k);
        }
        foreach(['DATAFORSEO_LOGIN','DATAFORSEO_PASSWORD','GROQ_API_KEY'] as $key){
            $v=$input[$key]??'';
            if(!is_string($v)||strlen($v)>1024||preg_match('/[\x00-\x1f]/',$v))throw new InvalidArgumentException();
            $env[$key]=$v;
        }
        $proc=proc_open([PHP_BINARY,'-d','display_errors=0','-d','log_errors=0',__DIR__.'/api_auth_check.php','--authenticate','--analysis-only'],
            [['pipe','r'],['pipe','w'],['pipe','w']],$pipes,dirname(__DIR__),$env,['bypass_shell'=>true]);
        if(!is_resource($proc))throw new RuntimeException();
        fclose($pipes[0]);
        $raw=stream_get_contents($pipes[1],16384);
        fclose($pipes[1]);fclose($pipes[2]);
        if(!in_array(proc_close($proc),[0,2],true))throw new RuntimeException();
        $rows=json_decode($raw,true,16,JSON_THROW_ON_ERROR)['providers'];
        $out=[];
        foreach(['groq','dataforseo'] as $name){
            $r=$rows[$name];
            $out[$name]=!$r['configured']?'NOT_CONFIGURED':($r['authenticated']?'AUTHENTICATED':
                (in_array($r['code'],['AUTH_INVALID','ACCESS_DENIED','RATE_LIMITED','PROVIDER_UNAVAILABLE','ACCOUNT_MISMATCH','CURL_UNAVAILABLE'],true)?$r['code']:'UNVERIFIED'));
        }
        echo json_encode($out,JSON_THROW_ON_ERROR);
    }catch(Throwable){http_response_code(500);echo '{"error":"CHECK_FAILED"}';}
    exit;
}
if($method!=='GET'){http_response_code(405);exit;}
?>
<!doctype html><html lang="ru"><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>AIVisiory · Проверка доступа</title>
<style>
body{margin:8vh auto;padding:0 20px;max-width:620px;background:#f2f6fa;font:16px/1.55 system-ui;color:#132d47}
main{background:white;border:1px solid #dbe2ef;border-radius:20px;padding:6%}
h1{font-size:26px;line-height:1.3}strong,a{color:#145abd}
input,button{font:inherit;border:1px solid #bacddd;border-radius:8px;padding:10px 14px}
input{display:block;width:100%;box-sizing:border-box;margin:4px 0 14px}
button{background:#174db8;color:white;cursor:pointer;margin:4px 10px 4px 0}button:disabled{opacity:.55}
output{display:block;white-space:pre-wrap;overflow-wrap:anywhere;margin:12px 0}small{color:#536883}
</style><main><strong>AIVisiory · Локальная проверка</strong>
<?php if(!$google): ?>
<h1>Доступ к DataForSEO и Groq</h1>
<p>Можно проверить один сервис. Поля очищаются при отправке. Ключи используются только для проверки учётной записи и списка моделей.</p>
<form autocomplete="off">
<label>DataForSEO · Email<input type="email" id="login" maxlength="254"></label>
<label>DataForSEO · Пароль API<input type="password" id="password" autocomplete="new-password" maxlength="1024"></label>
<label>Groq · Ключ API<input type="password" id="groq" autocomplete="new-password" maxlength="164"></label>
<button>Проверить доступ</button></form><output aria-live="polite"></output>
<p><a href="/google" target="_blank" rel="noopener">Проверить подключения Google ↗</a></p>
<small>Проверка не запускает платный анализ и не сохраняет ключи в проекте.</small>
<script nonce="<?=$nonce?>">
const form=document.querySelector('form'),button=form.querySelector('button'),out=document.querySelector('output');
form.onsubmit=async e=>{
 e.preventDefault();
 const [login,password,groq]=form.querySelectorAll('input');
 if(!groq.value&&!login.value&&!password.value){out.textContent='Введите данные хотя бы одного сервиса.';return}
 if(Boolean(login.value)!==Boolean(password.value)){out.textContent='Укажите email и пароль API вместе.';return}
 const body=JSON.stringify({DATAFORSEO_LOGIN:login.value,DATAFORSEO_PASSWORD:password.value,GROQ_API_KEY:groq.value});
 form.reset();button.disabled=true;out.textContent='Проверяем…';
 try{
  const res=await fetch('/verify',{method:'POST',headers:{'Content-Type':'application/json'},body,redirect:'error'});
  if(!res.ok)throw Error();
  const rows=await res.json();
  const labels={AUTHENTICATED:'Доступ подтверждён',NOT_CONFIGURED:'Нет данных или неверный формат',AUTH_INVALID:'Провайдер отклонил ключ',ACCESS_DENIED:'Доступ запрещён',RATE_LIMITED:'Лимит запросов',UNVERIFIED:'Не удалось подтвердить доступ'};
  out.textContent=Object.entries(rows).map(([name,code])=>name+' — '+(labels[code]||code)).join('\n');
 }catch{out.textContent='Ошибка проверки. Проверьте PHP и cURL.'}finally{button.disabled=false}
};
</script>
<?php else: ?>
<?php require __DIR__.'/local_google_check.inc.php'; ?>
<?php endif; ?></main></html>
