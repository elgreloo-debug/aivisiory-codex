<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/support/LargeDatasetFixture.php';
require_once __DIR__.'/../src/Security.php';
use AIVisiory\Security\Security;
require_once __DIR__.'/../src/Finance/WalletTopUpRepository.php';
use AIVisiory\Finance\WalletTopUpRepository as TopUp;
$fixture=new LargeDatasetFixture();
$dir=sys_get_temp_dir().'/sandbox-http-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
$web=null;
try{
    session_save_path($dir);
    session_start(Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$fixture->tenant,'user_id'=>$fixture->user,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    $cookie=session_name().'='.session_id();
    session_write_close();
    $socket=stream_socket_server('tcp://127.0.0.1:0');
    $host=stream_socket_get_name($socket,false);
    fclose($socket);
    // Never call an external provider, even if validation regresses.
    $env=['AIVISIORY_PAYPAL_LIVE_WEBHOOK'=>'NO','AIVISIORY_PAYPAL_SANDBOX_WEB'=>'YES','AIVISIORY_PAYPAL_SANDBOX_APPROVED'=>'YES',
        'https_proxy'=>'http://127.0.0.1:1','no_proxy'=>''];
    foreach(['CLIENT_ID','CLIENT_SECRET','MERCHANT_ID','WEBHOOK_ID'] as $field)$env['PAYPAL_SANDBOX_'.$field]='fixture-only';
    $web=proc_open([PHP_BINARY,'-d','session.save_path='.$dir,'-S',$host,'-t','public','scripts/dev_router.php'],
        [['file','/dev/null','r'],['file',$dir.'/web.log','a'],['redirect',1]],$pipes,dirname(__DIR__),$env+getenv());
    for($i=0;$i<60;$i++){
        if($probe=@stream_socket_client('tcp://'.$host,$errno,$error,.1)){fclose($probe);break;}
        usleep(50000);
    }
    $request=static function(string $path,int $status,?string $body=null,string $type='application/json')use($host,$cookie):string{
        $uri=str_starts_with($path,'/')?$path:'/aivisiory/'.$path;
        $response=file_get_contents("http://$host$uri",false,stream_context_create(['http'=>[
            'method'=>$body===null?'GET':'POST','content'=>$body??'','ignore_errors'=>true,'follow_location'=>0,
            'header'=>"Cookie: $cookie\r\nContent-Type: $type\r\n",'timeout'=>6]]));
        if(!str_contains($http_response_header[0]," $status "))throw new RuntimeException($path.' '.$http_response_header[0]);
        return $response;
    };
    foreach(['en','ru','ua'] as $lang){
        $html=$request("dashboard/wallet?lang=$lang&paypal=return&token=UNKNOWN_ORDER",200);
        if(!str_contains($html,'paypal_start')||str_contains($html,'UNKNOWN_ORDER')||str_contains($html,'fixture-only'))
            throw new RuntimeException('Untrusted return or missing checkout form');
    }
    // An approved order must remain reachable after twenty newer attempts.
    $orders=[];
    for($i=0;$i<23;$i++){
        $user=$i===22?$fixture->other:$fixture->user;
        $key=($i===21?'live:':'web:').bin2hex(random_bytes(16));
        $intent=TopUp::create($fixture->db,$user,1000,$key);
        $orders[$i]=strtoupper(bin2hex(random_bytes(10)));
        TopUp::attachOrder($fixture->db,$user,$intent['id'],$orders[$i]);
    }
    $return='dashboard/wallet?paypal=return&token=';
    $html=$request($return.$orders[0],200);
    if(!str_contains($html,'→ $10.00 · '.$orders[0])||substr_count($html,'value="paypal_confirm"')!==20)
        throw new RuntimeException('Selected pending order lost at pagination boundary');
    foreach([$orders[21],$orders[22]] as $foreign){
        if(str_contains($request($return.$foreign,200),$foreign))throw new RuntimeException('Wrong checkout scope');
    }
    $request($return.'bad&token[]=invalid',200);
    $request('dashboard/wallet',403,'action=paypal_confirm&order=FAKEORDER','application/x-www-form-urlencoded');
    $request('/api/paypal/live/webhook',405);
    $request('/api/paypal/live/webhook',404,'{}');
    $request('api/paypal/live/webhook',404,'{}');
    $request('/api/paypal/webhook',400,'{}');
    $request('api/paypal/webhook',405);
    $request('api/paypal/webhook',415,'{}','text/plain');
    $request('api/paypal/webhook',400,'{}');
    echo "PASS wallet Sandbox HTTP EN/RU/UA, untrusted return, CSRF, webhook verb/type/signature\n";
}finally{
    if(is_resource($web)){proc_terminate($web);proc_close($web);}
    foreach([$fixture->user,$fixture->other] as $user){
        $fixture->db->prepare('DELETE t FROM wallet_topups t JOIN wallet_accounts w ON w.id=t.wallet_id WHERE w.user_id=?')->execute([$user]);
        $fixture->db->prepare('DELETE FROM wallet_accounts WHERE user_id=?')->execute([$user]);
    }
    $fixture->cleanup();
    foreach(glob($dir.'/*') as $file)unlink($file);
    rmdir($dir);
}
