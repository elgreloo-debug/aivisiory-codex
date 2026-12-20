<?php
declare(strict_types=1);

// Temporary Google read-only diagnostics. No database, persistent connection or refresh.
use AIVisiory\Google\{GoogleOAuth, GoogleConnections, LocalGoogleRead};
if (!in_array(PHP_SAPI,['cli','cli-server'],true)) { http_response_code(404); exit; }
ini_set('display_errors','0');
ini_set('zend.exception_ignore_args','1');
require_once __DIR__.'/../src/Google/GoogleOAuth.php';
require_once __DIR__.'/../src/Google/GoogleConnections.php';

const BASE = 'http://localhost:8123';
const CALLBACK_PATH = '/aivisiory/oauth/google/callback';
const HOME_PATH = '/aivisiory/check';
const SERVICES = ['GSC'=>'Google Search Console','GA4'=>'Google Analytics 4'];

function failProbe(string $message): never {
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

if (PHP_SAPI === 'cli') {
    if (getenv('AIVISIORY_DSN') || !in_array(getenv('AIVISIORY_ENV'),[false,'test'],true)) failProbe('Use an isolated test terminal.');
    if (!extension_loaded('curl') || !extension_loaded('openssl') || !function_exists('proc_open')) failProbe('Need PHP curl, openssl and proc_open.');
    $files = isset($argv[1]) ? [$argv[1]] : glob(getenv('USERPROFILE').'/Downloads/client_secret*.json');
    if (!$files || count($files)!==1) failProbe('Specify exactly one downloaded OAuth JSON path.');
    $path = realpath($files[0]);
    if (!$path || !is_file($path) || is_link($files[0]) || filesize($path)>65536
        || str_starts_with(strtolower($path),strtolower(dirname(__DIR__).DIRECTORY_SEPARATOR))) failProbe('Choose a private JSON outside the project.');
    $web = json_decode((string)@file_get_contents($path),true,16)['web']??null;
    if (!is_array($web) || !is_array($web['redirect_uris']??null) || !in_array(BASE.CALLBACK_PATH,$web['redirect_uris'],true)
        || !is_string($web['client_id']??null) || !preg_match('/^[a-zA-Z0-9_-]+\.apps\.googleusercontent\.com$/D',$web['client_id'])
        || !is_string($web['client_secret']??null) || !preg_match('/^[!-~]{8,512}$/D',$web['client_secret'])) failProbe('Check web client and redirect URI '.BASE.CALLBACK_PATH);
    $socket = @stream_socket_server('tcp://127.0.0.1:8123');
    if (!$socket) failProbe('Port 8123 is busy.');
    fclose($socket);
    umask(0077);
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'aiv-check-'.bin2hex(random_bytes(16));
    if (!mkdir($dir,0700)) failProbe('No private temporary directory.');
    $ticket = bin2hex(random_bytes(24));
    $env = getenv();
    unset($env['PHP_CLI_SERVER_WORKERS']);
    $env = [
        'AIVISIORY_ENV'=>'test','AIVISIORY_DISPOSABLE_DB'=>'YES','AIVISIORY_LOCAL_GOOGLE_READ'=>'YES',
        'AIVISIORY_GOOGLE_CLIENT_ID'=>$web['client_id'],'AIVISIORY_GOOGLE_CLIENT_SECRET'=>$web['client_secret'],
        'AIVISIORY_GOOGLE_REDIRECT_URI'=>BASE.CALLBACK_PATH,'AIVISIORY_TOKEN_ENCRYPTION_KEY'=>base64_encode(random_bytes(32)),
        'AIV_PROBE_TICKET'=>$ticket,'AIV_PROBE_END'=>(string)(time()+900)
    ] + $env;
    $null = PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null';
    $server = proc_open([PHP_BINARY,'-d','log_errors=0','-d','display_errors=0','-d','session.save_path='.$dir,
        '-S','127.0.0.1:8123','-t',$dir,__FILE__],
        [['file',$null,'r'],['file',$null,'w'],['file',$null,'w']],$pipes,__DIR__,$env,['bypass_shell'=>true]);
    register_shutdown_function(static function() use ($server,$dir) {
        if (is_resource($server)) { proc_terminate($server); proc_close($server); }
        foreach (glob($dir.'/sess_*')?:[] as $f) @unlink($f);
        @rmdir($dir);
    });
    usleep(500000);
    if (!is_resource($server) || !proc_get_status($server)['running']) failProbe('Cannot start localhost.');
    $link = BASE.HOME_PATH.'?start='.$ticket;
    echo "AIVisiory | GSC + GA4 | read-only | 15 min\n$link\nPress Enter to stop.\n";
    if (PHP_OS_FAMILY==='Windows' && function_exists('popen')) {
        // Only a fixed localhost URL and a generated hexadecimal nonce reach cmd.
        $launch = @popen('start "" msedge.exe --inprivate --new-window "'.$link.'"','r');
        if (is_resource($launch)) pclose($launch);
    }
    fgets(STDIN);
    exit;
}

function denyProbe(): never { http_response_code(403); exit('Доступ закрыт. Запустите проверку заново.'); }
function homeProbe(): never { header('Location: '.HOME_PATH,true,303); exit; }
function escProbe(string $s): string { return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }

header('Content-Type: text/html; charset=UTF-8');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'self' https://accounts.google.com");
$ticket = (string)getenv('AIV_PROBE_TICKET');
if (strlen($ticket)!==48 || time()>=(int)getenv('AIV_PROBE_END') || !LocalGoogleRead::enabled()) denyProbe();
$route = explode('?',$_SERVER['REQUEST_URI'],2)[0];
$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($route,[HOME_PATH,CALLBACK_PATH],true)) { http_response_code(404); exit; }
session_name('AIVPROBE');
session_start(['use_strict_mode'=>1,'use_only_cookies'=>1,'cookie_httponly'=>1,'cookie_samesite'=>'Lax','cookie_path'=>'/aivisiory/']);
if ($route===HOME_PATH && $method==='GET' && isset($_GET['start'])) {
    if (!is_string($_GET['start']) || !hash_equals($ticket,$_GET['start'])) denyProbe();
    session_regenerate_id(true);
    $_SESSION=['csrf'=>bin2hex(random_bytes(24))];
    homeProbe();
}
if (!isset($_SESSION['csrf'])) denyProbe();
try {
    if ($route===CALLBACK_PATH) {
        if ($method!=='GET' || !is_string($_GET['state']??null)) denyProbe();
        $pending=GoogleOAuth::consume($_SESSION,$_GET['state'],1,1);
        $source=$pending['source'];
        if (isset($_GET['error'])) {
            $_SESSION['message']=$source.' — разрешение не получено.';
            homeProbe();
        }
        $code=$_GET['code']??null;
        if (!is_string($code) || $code==='' || strlen($code)>4096) denyProbe();
        $tokens=GoogleOAuth::exchange($code,$pending['verifier']);
        GoogleOAuth::validateTokens($tokens,$source);
        $resources=GoogleConnections::resources($tokens['access_token'],$source);
        $_SESSION['data'][$source]=GoogleOAuth::encrypt(json_encode([$tokens['access_token'],$resources],JSON_THROW_ON_ERROR));
        $_SESSION['message']=$source.' — доступ подтверждён. Ресурсов найдено '.count($resources).'.';
        homeProbe();
    }
    if ($method==='POST') {
        $source=$_POST['source']??null;
        if (!is_string($_POST['csrf']??null) || !hash_equals($_SESSION['csrf'],$_POST['csrf'])
            || !is_string($source) || !isset(SERVICES[$source])) denyProbe();
        if (isset($_POST['connect'])) {
            unset($_SESSION['data'][$source],$_SESSION['result'][$source]);
            $url=GoogleOAuth::begin($_SESSION,1,1,1,$source,'ru');
            header('Location: '.str_replace('access_type=offline','access_type=online',$url),true,303);
            exit;
        }
        $index=filter_var($_POST['choice']??null,FILTER_VALIDATE_INT);
        $data=$_SESSION['data'][$source]??'';
        if ($index===false || $data==='' || !is_string($_POST['version']??null)
            || !hash_equals(hash('sha256',$data),$_POST['version'])) denyProbe();
        [$token,$list]=json_decode(GoogleOAuth::decrypt($data),true,64,JSON_THROW_ON_ERROR);
        $id=$list[$index]['id']??null;
        if (!$id) denyProbe();
        unset($_SESSION['result'][$source]);
        if ($source==='GSC') {
            $day=new DateTimeImmutable('today',new DateTimeZone('America/Los_Angeles'));
            $report=GoogleOAuth::requestJson('https://searchconsole.googleapis.com/webmasters/v3/sites/'.rawurlencode($id).'/searchAnalytics/query',
                ['startDate'=>$day->modify('-9 days')->format('Y-m-d'),'endDate'=>$day->modify('-3 days')->format('Y-m-d'),'rowLimit'=>1],$token);
            $clicks=$report['rows'][0]['clicks']??null;
            $result=is_numeric($clicks)?'Клики за 7 дней с задержкой 3 дня — '.$clicks:null;
        } else {
            if (!preg_match('~^properties/[1-9][0-9]*$~D',$id)) denyProbe();
            $report=GoogleOAuth::requestJson('https://analyticsdata.googleapis.com/v1beta/'.$id.':runReport',
                ['dateRanges'=>[['startDate'=>'7daysAgo','endDate'=>'yesterday']],'metrics'=>[['name'=>'sessions']]],$token);
            $sessions=$report['rows'][0]['metricValues'][0]['value']??null;
            $result=is_numeric($sessions)?'Сеансы за 7 дней по вчерашний день — '.$sessions:null;
        }
        $_SESSION['result'][$source]=$id.' · '.($result??'Показатель не получен. Проверьте период и права.');
        homeProbe();
    }
    if ($method!=='GET') denyProbe();
} catch (Throwable $e) {
    $_SESSION['message']=match ($e->getMessage()) {
        'OAUTH_STATE_INVALID'=>'Срок запроса истёк. Начните подключение заново.',
        'GOOGLE_SCOPE_MISSING','GOOGLE_SCOPE_UNEXPECTED'=>'Права отличаются от запрошенных. Доступ отклонён.',
        default=>'Не удалось получить ответ Google. Проверьте доступ, включённые API и сертификаты PHP.'
    };
    homeProbe();
}
?>
<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>AIVisiory · Проверка Google</title>
<style>body{background:#f2f6fb;color:#132e49;font:17px/1.5 system-ui;max-width:740px;margin:5vh auto;padding:1em}section{margin:18px 0;padding:1.3em;background:white;border-radius:16px}h2{margin:0 0 16px}button,select{font:inherit;padding:.6em;border-radius:8px;max-width:100%;margin:5px 0}button{background:#1252b0;color:white;border:0;cursor:pointer}strong{color:#155336}</style>
<h1>AIVisiory · Проверка Google</h1>
<p>Только чтение. Подключения временные, данные в проект не записываются. После проверки нажмите Enter в командной строке.</p>
<p role="status"><?=escProbe($_SESSION['message']??'')?></p>
<?php unset($_SESSION['message']); foreach(SERVICES as $source=>$name): ?>
<section><h2><?=escProbe($name)?></h2>
<form method="post"><input type="hidden" name="csrf" value="<?=$_SESSION['csrf']?>"><input type="hidden" name="source" value="<?=$source?>">
<button name="connect" formnovalidate><?=isset($_SESSION['data'][$source])?'Подключить заново':'Подключить '.$source?></button>
<?php if(isset($_SESSION['data'][$source])):
$data=$_SESSION['data'][$source];
[, $resources]=json_decode(GoogleOAuth::decrypt($data),true,64,JSON_THROW_ON_ERROR); ?>
<p>Доступных ресурсов — <?=count($resources)?></p>
<?php if ($resources): ?>
<input type="hidden" name="version" value="<?=hash('sha256',$data)?>">
<label>Ресурс <select name="choice" required><option value="" selected disabled>Выберите вручную</option>
<?php foreach ($resources as $i=>$r): ?><option value="<?=$i?>"><?=escProbe($r['name'])?></option><?php endforeach; ?>
</select></label> <button>Проверить отчёт</button>
<?php endif; endif; ?></form><strong><?=escProbe($_SESSION['result'][$source]??'')?></strong></section>
<?php endforeach; ?></html>
