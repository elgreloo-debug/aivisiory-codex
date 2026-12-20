<?php
declare(strict_types=1);
use AIVisiory\Google\{GoogleOAuth,ResourceChoice,LocalGoogleRead};
require_once __DIR__.'/../src/Google/GoogleOAuth.php';
require_once __DIR__.'/../src/Google/ResourceChoice.php';

require_once __DIR__.'/../src/Google/GoogleProject.php';
use AIVisiory\Google\GoogleProject;
function choiceCheck(bool $value,string $label):void {
    if(!$value)throw new RuntimeException($label);
}
if(PHP_SAPI==='cli-server'){
    if(getenv('AIVISIORY_GOOGLE_CLIENT_ID')!=='fixture-only')exit;
    if(!LocalGoogleRead::enabled()){echo 'disabled';exit;}
    $state=[];
    $grant=['access_token'=>'dummy-access-token','refresh_token'=>'dummy-refresh-token','expires_in'=>3600];
    foreach(['GSC','GA4'] as $only){
        try{
            GoogleProject::stage($state,1,1,$grant+['scope'=>implode(' ',GoogleOAuth::scopes($only))],[]);
            throw new LogicException('Partial grant');
        }catch(RuntimeException $e){choiceCheck($e->getMessage()==='GOOGLE_SCOPE_MISSING','Partial consent');}
        choiceCheck(!$state,'Unexpected draft');
    }
    $grant['scope']=implode(' ',GoogleOAuth::scopes('BOTH'));
    GoogleProject::stage($state,1,1,$grant,['sub'=>'12345']);
    choiceCheck(!str_contains(serialize($state),'dummy-'),'Draft encryption');
    choiceCheck(GoogleProject::grant($state,1,1)[0]['access_token']===$grant['access_token'],'Grant');
    foreach([[1,2,0],[2,1,0],[1,1,301]] as [$tenant,$user,$age]){
        $copy=$state;
        $copy['google_new_project']['created']-=$age;
        try{GoogleProject::grant($copy,$tenant,$user);throw new LogicException('Draft scope');}
        catch(RuntimeException $e){choiceCheck(!$copy && $e->getMessage()==='RESOURCE_LIST_EXPIRED','Draft isolation');}
    }
    foreach(['sc-domain:site.example','https://site.example/path/'] as $site)
        choiceCheck(GoogleProject::hostname($site)==='site.example','Project from GSC');
    $state=[];
    foreach(['GSC','GA4'] as $type){
        $url=GoogleOAuth::begin($state,1,1,1,$type);
        parse_str(parse_url($url,PHP_URL_QUERY),$params);
        choiceCheck($params['prompt']==='select_account consent','Explicit account choice and consent required');
        $read=$type==='GSC'?'webmasters.readonly':'analytics.readonly';
        choiceCheck($params['scope']==="https://www.googleapis.com/auth/$read openid email",'Incorrect scope');
        choiceCheck($params['redirect_uri']===getenv('AIVISIORY_GOOGLE_REDIRECT_URI'),'Callback mismatch');
    }
    foreach(['https://www.googleapis.com/webmasters/v3/sites','https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200'] as $list)
        LocalGoogleRead::checkEndpoint($list,null);
    foreach(['https://analyticsdata.googleapis.com/v1beta/properties/123:runReport','https://searchconsole.googleapis.com/webmasters/v3/sites/sc-domain%3Aaivisiory.com/searchAnalytics/query'] as $report)
        LocalGoogleRead::checkEndpoint($report,null,true);
    foreach(['https://www.googleapis.com/webmasters/v3/sites/new','https://oauth2.googleapis.com/revoke','https://analyticsadmin.googleapis.com/v1beta/properties/12'] as $write){
        try{LocalGoogleRead::checkEndpoint($write,[]);throw new LogicException('Unexpected endpoint allowed');}
        catch(RuntimeException $e){choiceCheck($e->getMessage()==='GOOGLE_ENDPOINT_INVALID','Endpoint status');}
    }
    foreach(['en','ru','uk'] as $lang)foreach(['GSC','GA4'] as $type)foreach([false,true] as $found){
        $rows=[['id'=>'other','name'=>'<script>bad</script>']];
        if($found&&$type==='GSC')$rows[]=['id'=>'sc-domain:aivisiory.com','name'=>'sc-domain:aivisiory.com'];
        $html=ResourceChoice::render($rows,$type,$lang,'sample','label','save','aivisiory.com');
        if($type==='GSC' && !$found){choiceCheck(!str_contains($html,'<option') && !str_contains($html,'<button') && str_contains($html,'aivisiory.com'),'No matching GSC resource');continue;}
        choiceCheck(substr_count($html,' selected')===1&&str_contains($html,'value="" selected disabled')&&!str_contains($html,'<script>'),'Implicit choice or markup');
        choiceCheck(str_contains($html,'★')===($type==='GSC'&&$found),'Wrong suggestion');
        choiceCheck(str_contains($html,'aivisiory.com')===($type==='GSC'),'Unexpected domain');
    }
    echo 'verified';exit;
}
if(PHP_SAPI!=='cli')exit;
choiceCheck(!LocalGoogleRead::enabled(),'CLI access');
$rows=array_map(static fn($id)=>['id'=>$id,'name'=>$id],['https://example.org/','sc-domain:example.org','https://example.org.invalid/']);
$html=ResourceChoice::render($rows,'GSC','ru','sample','label','save','example.org');
choiceCheck(substr_count($html,'★')===2 && !str_contains($html,'★ https://example.org.invalid/') && !str_contains($html,'aivisiory.com') && substr_count($html,' selected')===1,'Exact project host, no automatic selection');
$session=[];$scope=[1,2,3,4,'GSC'];$site='sc-domain:aivisiory.com';
$issue=static function()use(&$session,$scope,$site){return ResourceChoice::issue($session,$scope,[['id'=>$site]],100);};
$key=$issue();
ResourceChoice::consume($session,$scope,$key,$site,101);
foreach([[$scope,$site,101,true],[$scope,"other",101,false],[$scope,$site,400,false],
    [[1,2,4,4,"GSC"],$site,101,false],[[1,2,3,4,"GA4"],$site,101,false],[[1,2,3,5,"GSC"],$site,101,false]] as [$bound,$input,$time,$replay]){
    $nonce=$replay?$key:$issue();
    try{ResourceChoice::consume($session,$bound,$nonce,$input,$time);throw new LogicException('Bad choice');}
    catch(RuntimeException $e){choiceCheck($e->getMessage()==='RESOURCE_LIST_EXPIRED','Refusal reason');}
}
$socket=stream_socket_server('tcp://127.0.0.1:0');
$port=explode(':',stream_socket_get_name($socket,false))[1];
fclose($socket);
$env=['AIVISIORY_ENV'=>'test','AIVISIORY_DISPOSABLE_DB'=>'YES','AIVISIORY_LOCAL_GOOGLE_READ'=>'YES',
    'AIVISIORY_GOOGLE_CLIENT_ID'=>'fixture-only','AIVISIORY_GOOGLE_CLIENT_SECRET'=>'test',
    'AIVISIORY_TOKEN_ENCRYPTION_KEY'=>base64_encode(random_bytes(32)),
    'AIVISIORY_GOOGLE_REDIRECT_URI'=>"http://localhost:$port/aivisiory/oauth/google/callback"];
foreach(['PHPRC','LD_LIBRARY_PATH','PHP_INI_SCAN_DIR','PATH'] as $k)if(getenv($k)!==false)$env[$k]=getenv($k);
$p=proc_open([PHP_BINARY,'-S',"127.0.0.1:$port",__FILE__],[['file','/dev/null','r'],['file','/dev/null','w'],STDERR],$pipes,null,$env);
try{
    $read=static function($headers)use($port){
        $context=stream_context_create(['http'=>['header'=>$headers,'timeout'=>3,'follow_location'=>0]]);
        return @file_get_contents("http://127.0.0.1:$port/",false,$context);
    };
    $host="Host: localhost:$port\r\n";
    for($i=0;$i<50;$i++){usleep(20000);$body=$read($host);if($body!==false)break;}
    choiceCheck($body==='verified','Loopback server validation');
    choiceCheck($read($host."X-Forwarded-For: 127.0.0.1\r\n")==='disabled','Proxy accepted');
    choiceCheck($read("Host: example.org\r\n")==='disabled','Other host accepted');
}finally{proc_terminate($p);proc_close($p);}
echo "PASS local OAuth scopes, 12 selector states, endpoint limits, host and choice isolation\n";
