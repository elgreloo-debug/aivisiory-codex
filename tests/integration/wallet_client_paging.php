<?php
declare(strict_types=1);
// Exercise the actual client handler on a loopback server and two independent accounts.
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;
function walletCheck(bool $ok,string $why):void {
    if(!$ok)throw new RuntimeException($why);
}
$fixture=new LargeDatasetFixture();
$db=$fixture->db;
$dir=sys_get_temp_dir().'/client-wallet-'.bin2hex(random_bytes(10));
mkdir($dir,0700);
$web=null;$ids=[];
try{
    foreach([$fixture->user,$fixture->other] as $uid){
        $db->prepare("INSERT INTO wallet_accounts(user_id,currency) VALUES(?,'USD')")->execute([$uid]);
        $ids[]=(int)$db->lastInsertId();
    }
    $deposit=static function(int $wallet,int $amount)use($db):void{
        $db->beginTransaction();
        $db->prepare('UPDATE wallet_accounts SET available_cents=available_cents+?,version=version+1 WHERE id=?')->execute([$amount,$wallet]);
        $db->prepare("INSERT INTO wallet_ledger(wallet_id,event_key,event_type,available_delta_cents,reserved_delta_cents)
            VALUES(?,?,'TOPUP',?,0)")->execute([$wallet,bin2hex(random_bytes(16)),$amount]);
        $db->commit();
    };
    for($i=1;$i<=42;$i++)$deposit($ids[0],1000+$i);
    $deposit($ids[1],88888);
    session_save_path($dir);
    session_start(Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$fixture->tenant,'user_id'=>$fixture->user,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    $cookie=session_name().'='.session_id();
    session_write_close();
    $socket=stream_socket_server('tcp://127.0.0.1:0');
    $host=stream_socket_get_name($socket,false);
    fclose($socket);
    $web=proc_open([PHP_BINARY,'-d','session.save_path='.$dir,'-S',$host,'-t','public','scripts/dev_router.php'],
        [['file','/dev/null','r'],['file',$dir.'/web.log','a'],['redirect',1]],$pipes,dirname(__DIR__,2));
    for($i=0;$i<60;$i++){
        if($probe=@stream_socket_client('tcp://'.$host,$errno,$error,.1)){fclose($probe);break;}
        usleep(50000);
    }
    $get=static function(string $query,int $status=200)use($host,$cookie):string{
        $body=file_get_contents("http://$host/aivisiory/dashboard/wallet?".$query,false,
            stream_context_create(['http'=>['header'=>"Cookie: $cookie\r\n",'ignore_errors'=>true,'follow_location'=>0,'timeout'=>8]]));
        walletCheck(str_contains($http_response_header[0]," $status "),'wallet status '.$http_response_header[0]);
        walletCheck(!str_contains($body,'$888.88'),'foreign operation');
        return $body;
    };
    $rows=static function(string $html):array{
        preg_match_all('~<tr><td>[^<]*</td><td>[^<]*</td><td>\$([0-9.]+)</td>~',$html,$matches);
        return array_map(static fn($v)=>(int)str_replace('.','',$v),$matches[1]);
    };
    $next=static function(string $html):string{
        walletCheck((bool)preg_match('/rel="next" href="\?([^"#]+)/',$html,$match),'next page');
        return html_entity_decode($match[1]);
    };
    $page=$get('lang=ru');
    walletCheck($rows($page)===range(1042,1023),'initial order');
    $deposit($ids[0],1043);
    $second=$get($next($page));
    walletCheck($rows($second)===range(1022,1003),'new entry shifted previous transactions');
    walletCheck($rows($get($next($second)))===[1002,1001],'missing final transactions');
    walletCheck(str_contains($second,'id="available-balance">$439.46<'),'current balance');
    $slice=$get($next($page).'&grid_fragment=1');
    walletCheck($rows($slice)===range(1022,1003)&&str_starts_with($slice,'<div data-grid-result="grid_"')
        &&!str_contains($slice,'id="available-balance"')&&!str_contains($slice,'name="csrf"')
        &&!str_contains($slice,'<script'),'fragment and concurrent insert');
    walletCheck($rows($get('grid_fragment=1&grid_q=%2410.03'))===[1003],'exact formatted value outside the initial slice');
    foreach(['%25','_','%24888.88'] as $literal)
        walletCheck($rows($get('grid_fragment=1&grid_q='.$literal))===[],'literal search and isolation');
    foreach(['en'=>'Top-up','ru'=>'пополнение','ua'=>'поповнення'] as $lang=>$term){
        $matched=$get('grid_fragment=1&lang='.$lang.'&grid_sort=change&grid_dir=asc&grid_q='.rawurlencode($term));
        walletCheck($rows($matched)===range(1001,1020),'visible operation label');
        walletCheck($rows($get($next($matched).'&grid_fragment=1'))===range(1021,1040),'filtered next slice');
    }
    foreach(['en','ru','ua'] as $lang){
        $first=$get('lang='.$lang.'&grid_blocks=2');
        walletCheck($rows($first)===range(1043,1004),'show more');
        walletCheck($rows($get('lang='.$lang.'&grid_sort=change&grid_dir=asc'))===range(1001,1020),'amount order');
        walletCheck($rows($get('lang='.$lang.'&grid_page=100'))===range(1043,1024),'expired page recovery');
    }
    foreach(['through=-1','through[]=1','through=1.0','grid_sort=bad','before=bad',
        'grid_fragment=1&grid_q[]=bad','grid_fragment=1&grid_blocks=2'] as $bad)$get($bad,422);
    echo "PASS authenticated client wallet, concurrent insert, isolation, totals, pagination, sort and cursor validation EN/RU/UA\n";
}finally{
    if(is_resource($web)){proc_terminate($web);proc_close($web);}
    if($db->inTransaction())$db->rollBack();
    foreach($ids as $id){
        $db->prepare('DELETE FROM wallet_ledger WHERE wallet_id=?')->execute([$id]);
        $db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$id]);
    }
    $fixture->cleanup();
    foreach(glob($dir.'/*') as $file)unlink($file);
    rmdir($dir);
}
