<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || getenv('AIVISIORY_ENV') !== 'test' || getenv('AIVISIORY_DISPOSABLE_DB') !== 'YES') exit(77);

$file = tempnam(sys_get_temp_dir(), 'google-test-');
$client = ['client_id'=>'fixture.apps.googleusercontent.com', 'client_secret'=>'fixture-secret-only',
    'redirect_uris'=>['http://localhost:8123/aivisiory/oauth/google/callback']];
$env = array_merge(getenv(), ['AIVISIORY_GOOGLE_CLIENT_ID'=>$client['client_id'],
    'AIVISIORY_GOOGLE_CLIENT_SECRET'=>$client['client_secret'], 'AIVISIORY_GOOGLE_REDIRECT_URI'=>'',
    'AIVISIORY_TOKEN_ENCRYPTION_KEY'=>base64_encode(random_bytes(32))]);

function launcherTest(array $args, array $env, bool $success, bool $web=false): void
{
    $proc = proc_open([PHP_BINARY,'scripts/google_local.php',...$args],
        [['pipe','r'],['pipe','w'],['redirect',1]],$pipes,dirname(__DIR__),$env);
    $output = '';
    try {
        if ($web) {
            $output = (string)fgets($pipes[1]).(string)fgets($pipes[1]);
            if (!str_contains($output,'http://localhost:8123')) throw new Exception('Start failed');
            foreach (['login?lang=ru'=>200,'oauth/google/callback?code=fixture-code'=>403] as $path=>$expected) {
                $h = curl_init('http://localhost:8123/aivisiory/'.$path);
                curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>4,CURLOPT_PROXY=>'',
                    CURLOPT_RESOLVE=>['localhost:8123:127.0.0.1']]);
                $page = curl_exec($h);
                if (!$page || curl_getinfo($h,CURLINFO_HTTP_CODE)!==$expected || str_contains($page,'fixture-code')
                    || str_contains($page,'fixture-secret-only')) throw new Exception('Unexpected HTTP response');
            }
        }
    } finally {
        fclose($pipes[0]);
        $output .= stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $status = proc_close($proc);
    }
    if ($status !== ($success ? 0 : 1) || str_contains($output,'fixture-secret-only')
        || str_contains($output,'fixture-code') || str_contains($output,$env['AIVISIORY_TOKEN_ENCRYPTION_KEY'])) {
        throw new Exception('Launcher result or redaction failed');
    }
}
try {
    file_put_contents($file,json_encode(['web'=>$client]));
    launcherTest(['check'], $env, true);
    launcherTest(['check',$file], ['AIVISIORY_GOOGLE_CLIENT_SECRET'=>'']+$env,true);
    launcherTest(['check'], ['AIVISIORY_ENV'=>'production']+$env,false);
    launcherTest(['check'], ['AIVISIORY_DISPOSABLE_DB'=>'NO']+$env,false);
    launcherTest(['check'], ['AIVISIORY_TOKEN_ENCRYPTION_KEY'=>'bad-key']+$env,false);
    launcherTest(['check'], ['AIVISIORY_GOOGLE_CLIENT_SECRET'=>'']+$env,false);
    launcherTest(['check'], ['AIVISIORY_GOOGLE_REDIRECT_URI'=>'https://example.org/']+$env,false);
    launcherTest(['start',$file], $env,true,true);
    $client['redirect_uris'][0] .= '/';
    file_put_contents($file,json_encode(['web'=>$client]));
    launcherTest(['check',$file], $env,false);
    file_put_contents($file,'invalid');
    launcherTest(['check',$file], $env,false);
} finally { unlink($file); }
echo "PASS local launcher, 10 scenarios including HTTP login and rejected callback\n";
