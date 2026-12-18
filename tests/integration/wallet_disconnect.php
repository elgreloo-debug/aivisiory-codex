<?php
declare(strict_types=1);
// Run only in the dedicated CI MySQL service. No application or shared database.
$dsn='mysql:host=127.0.0.1;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4';
if(getenv('GITHUB_ACTIONS')!=='true'||getenv('AIVISIORY_DSN')!==$dsn||getenv('AIVISIORY_ENV')!=='test'
    ||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIVISIORY_ISOLATED_FAULT_DB')!=='YES')exit(77);
$mode=$argv[1]??'';
if(!in_array($mode,['mysql','network'],true))exit(2);
$env=getenv();
$env['AIVISIORY_FAULT_TMP']='YES';
$env['AIVISIORY_FAULT_ORIGINAL_DSN']=$dsn;
if($mode==='network'){
    $listener=stream_socket_server('tcp://127.0.0.1:0');
    $port=explode(':',stream_socket_get_name($listener,false))[1];
    $env['AIVISIORY_DSN']=str_replace('port=3306',"port=$port",$dsn);
}
$proc=proc_open([PHP_BINARY,__DIR__.'/db_fault_wallet_20261115.php',$mode,'verification/db-network-soak-2026-11-15/'.$mode],
    [['file','/dev/null','r'],['pipe','w'],STDERR],$pipes,null,$env);
try{
    // The fixture opens its connection before sending its temporary path.
    stream_set_blocking($pipes[1],false);
    if($mode==='network'){
        $client=stream_socket_accept($listener,10);
        $server=stream_socket_client('tcp://127.0.0.1:3306');
    }
    $deadline=microtime(true)+35;
    $dir='';
    while(true){
        if(!$dir&&($line=fgets($pipes[1]))!==false){
            $dir=trim($line);
            if($dir!==sys_get_temp_dir().'/aiv-fault-'.proc_get_status($proc)['pid'])throw new RuntimeException('unexpected fixture path');
        }
        if($dir&&is_file("$dir/ready.json"))break;
        if(microtime(true)>$deadline||feof($pipes[1]))throw new RuntimeException('fixture not ready');
        if($mode==='mysql'){usleep(50000);continue;}
        $r=[$client,$server];$w=$e=null;
        stream_select($r,$w,$e,0,50000);
        foreach($r as $from){
            $buf=fread($from,65536);
            if(!$buf||fwrite($from===$client?$server:$client,$buf)!==strlen($buf))throw new RuntimeException('relay failed');
        }
    }
    if($mode==='network'){
        stream_socket_shutdown($listener,STREAM_SHUT_RDWR);
        fclose($client);fclose($server);fclose($listener);
        echo "Private relay closed before commit\n";
        $probe=proc_open(["timeout","12",PHP_BINARY,"scripts/db_ready.php"],[['file','/dev/null','r'],['file','/dev/null','w'],['pipe','w']],$probePipes,null,$env);
        $error=trim(stream_get_contents($probePipes[2]));fclose($probePipes[2]);
        if(proc_close($probe)!==1||$error!=='DB_NOT_READY')throw new RuntimeException('outage not detected');
    }else{
        $container=getenv('CI_MYSQL_SERVICE_ID');
        if(!preg_match('/^[a-f0-9]{64}$/D',$container))throw new RuntimeException('missing CI MySQL service');
        foreach(['kill','start'] as $action){
            $job=proc_open(['docker',$action,$container],[['file','/dev/null','r'],['file','/dev/null','w'],STDERR],$unused);
            if(proc_close($job)!==0)throw new RuntimeException('disposable MySQL restart failed');
        }
        $deadline=microtime(true)+60;
        do{
            try{$fresh=new PDO($dsn,getenv('AIVISIORY_DB_USER'),getenv('AIVISIORY_DB_PASSWORD'));break;}
            catch(PDOException $e){usleep(500000);}
        }while(microtime(true)<$deadline);
        if(!isset($fresh))throw new RuntimeException('restart timeout');
    }
    echo "Resuming fixture after $mode interruption\n";
    file_put_contents("$dir/continue","resume");
    stream_set_blocking($pipes[1],true);
    $result=json_decode(trim(stream_get_contents($pipes[1])),true,16,JSON_THROW_ON_ERROR);
    fclose($pipes[1]);
    if(proc_close($proc)!==0||$result['status']!=='PASS'||$result['mode']!==$mode)throw new RuntimeException('wallet not restored');
    echo json_encode($result),PHP_EOL;
}finally{
    if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}
}
