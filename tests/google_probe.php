<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli'||PHP_OS_FAMILY!=='Linux') exit(77);
function checkProbe(bool $ok,string $step): void { if (!$ok) throw new RuntimeException($step); }
$tmp=sys_get_temp_dir().'/probe-test-'.bin2hex(random_bytes(8));
mkdir($tmp.'/Downloads',0700,true);
$fixture=$tmp.'/Downloads/client_secret_2_test.apps.googleusercontent.com.json';
$callback='http://localhost:8123/aivisiory/oauth/google/callback';
file_put_contents($fixture,json_encode(['web'=>['client_id'=>'fixture.apps.googleusercontent.com','client_secret'=>'test-only-no-secret','redirect_uris'=>[$callback]]]));
$env=getenv();
unset($env['AIVISIORY_DSN'],$env['AIVISIORY_ENV']);
$env['USERPROFILE']=$tmp;
$proc=proc_open([PHP_BINARY,'scripts/google_probe.php'],[['pipe','r'],['pipe','w'],['redirect',1]],$pipes,dirname(__DIR__),$env);
try {
    $title=fgets($pipes[1]);
    $start=trim((string)fgets($pipes[1]));
    checkProbe(str_starts_with($start,'http://localhost:8123/aivisiory/check?start='),'start');
    $h=curl_init();
    curl_setopt_array($h,[CURLOPT_COOKIEFILE=>'',CURLOPT_RETURNTRANSFER=>true,CURLOPT_PROXY=>'',CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_TIMEOUT=>5,CURLOPT_RESOLVE=>['localhost:8123:127.0.0.1']]);
    $request=static function(string $url,int $status,?array $form=null)use($h):string{
        curl_setopt($h,CURLOPT_URL,$url);
        if ($form===null) curl_setopt($h,CURLOPT_HTTPGET,true);
        else curl_setopt($h,CURLOPT_POSTFIELDS,http_build_query($form));
        $body=curl_exec($h);
        checkProbe(is_string($body)&&curl_getinfo($h,CURLINFO_HTTP_CODE)===$status&&!str_contains($body,'test-only-no-secret'),'HTTP '.$status);
        return $body;
    };
    $home=explode('?',$start)[0];
    $request($home,403);
    $request($start,303);
    $page=$request($home,200);
    checkProbe(preg_match('/name="csrf" value="([a-f0-9]+)"/',$page,$csrf)===1,'session');
    $request($home,403,['source'=>'GA4','connect'=>'']);
    $request($home,403,['source'=>'GA4','csrf'=>$csrf[1],'choice'=>'0']);
    foreach (['GSC'=>'webmasters','GA4'=>'analytics'] as $source=>$scope){
        $request($home,303,['csrf'=>$csrf[1],'source'=>$source,'connect'=>'']);
        $url=curl_getinfo($h,CURLINFO_REDIRECT_URL);
        checkProbe(str_starts_with($url,'https://accounts.google.com/o/oauth2/v2/auth?'),'Google');
        parse_str(parse_url($url,PHP_URL_QUERY),$q);
        checkProbe($q['scope']==="https://www.googleapis.com/auth/$scope.readonly openid email"&&
            $q['access_type']==='online'&&$q['redirect_uri']===$callback&&$q['code_challenge_method']==='S256'&&!isset($q['client_secret']),'scope');
        $denial=$callback.'?state='.$q['state'].'&error=access_denied';
        $request($denial,303);
        checkProbe(str_contains($request($home,200),'разрешение не получено'),'denial');
        $request($denial,303);
        checkProbe(str_contains($request($home,200),'истёк'),'replay');
    }
    echo "PASS no database, isolated browser session, scopes, PKCE, CSRF, denial and replay\n";
} finally {
    fclose($pipes[0]);fclose($pipes[1]);proc_close($proc);
    unlink($fixture);rmdir(dirname($fixture));rmdir($tmp);
}
