<?php
declare(strict_types=1);
// Standalone Linux integration check. No redirects to Google and no existing MySQL.
if (PHP_SAPI !== 'cli' || PHP_OS_FAMILY !== 'Linux') exit(77);
chdir(dirname(__DIR__));
$env = getenv();
foreach (array_keys($env) as $key) if (str_starts_with($key,'AIVISIORY_')) unset($env[$key]);
$env['HOME'] = sys_get_temp_dir().'/aiv-demo-test-'.bin2hex(random_bytes(8));
mkdir($env['HOME'].'/Downloads',0700,true);
$file = $env['HOME'].'/Downloads/aivisiory-google.json';
$callback = 'http://localhost:8123/aivisiory/oauth/google/callback';
$web = ['client_id'=>'testing.apps.googleusercontent.com','client_secret'=>'fixture-secret-only','redirect_uris'=>[$callback]];
file_put_contents($file,json_encode(['web'=>$web]));
$proc = proc_open([PHP_BINARY,'scripts/google_local.php','demo'],
    [['pipe','r'],['pipe','w'],['redirect',1]],$pipes,null,$env);
function demoCheck(bool $ok, string $step): void {
    if (!$ok) throw new RuntimeException("FAIL $step");
}
try {
    $log = '';
    while (($line = fgets($pipes[1])) !== false) {
        $log .= $line;
        if (str_contains($line,'Enter')) break;
    }
    demoCheck(!str_contains($log,$web['client_secret']) && preg_match('/Временный пароль ([0-9a-f]{32})/', $log, $pass) === 1,'demo startup');
    $http = curl_init();
    curl_setopt_array($http,[CURLOPT_COOKIEFILE=>'', CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>8,CURLOPT_RESOLVE=>['localhost:8123:127.0.0.1']]);
    $request = static function(string $route, int $status, ?array $form=null) use($http): string {
        curl_setopt($http,CURLOPT_URL,'http://localhost:8123/aivisiory/'.$route);
        if ($form === null) curl_setopt($http,CURLOPT_HTTPGET,true);
        else curl_setopt($http,CURLOPT_POSTFIELDS,http_build_query($form));
        $body = curl_exec($http);
        demoCheck(is_string($body) && curl_getinfo($http,CURLINFO_HTTP_CODE)===$status,'HTTP '.$status);
        return $body;
    };
    $csrf = static function(string $html): string {
        demoCheck(preg_match('/name="csrf"[^>]*value="([0-9a-f]{64})"/',$html,$m)===1,'CSRF');
        return $m[1];
    };
    $request('login?lang=ru',303,['csrf'=>$csrf($request('login?lang=ru',200)),
        'email'=>'local@example.invalid','password'=>$pass[1]]);
    $form = ['project_id'=>1,'lang'=>'ru','csrf'=>$csrf($request('google-resources?project_id=1&lang=ru',200))];
    foreach (['GSC'=>'webmasters','GA4'=>'analytics'] as $source=>$scope) {
        $request('google-connect',303,$form+['source'=>$source]);
        $url = curl_getinfo($http,CURLINFO_REDIRECT_URL);
        demoCheck(str_starts_with($url,'https://accounts.google.com/o/oauth2/v2/auth?'),'Google origin');
        parse_str(parse_url($url,PHP_URL_QUERY),$params);
        demoCheck($params['scope']==="https://www.googleapis.com/auth/$scope.readonly openid email"
            && $params['redirect_uri']===$callback && $params['client_id']===$web['client_id']
            && $params['code_challenge_method']==='S256' && !isset($params['client_secret'])
            && $params['include_granted_scopes']==='false','read-only '.$source);
        $states[$source]=$params['state'];
    }
    demoCheck($states['GSC']!==$states['GA4'],'state isolation');
    foreach ($states as $state) $request('oauth/google/callback?error=access_denied&state='.$state,403);
    $request('google-connect',403,['project_id'=>2]+$form+['source'=>'GSC']);
    echo "PASS isolated MySQL, login, GSC + GA4 PKCE, denied callbacks, invalid project\n";
} finally {
    fclose($pipes[0]);
    fclose($pipes[1]);
    proc_close($proc);
    unlink($file);
    rmdir(dirname($file));
    rmdir($env['HOME']);
}
