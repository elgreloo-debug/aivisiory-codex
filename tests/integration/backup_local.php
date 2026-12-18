<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Operations/StreamBackupRotation.php';
use AIVisiory\Operations\StreamBackupRotation;
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;')) exit(77);

$root=sys_get_temp_dir().'/scheduled-copy-'.bin2hex(random_bytes(8));
mkdir($root,0700);
mkdir("$root/copies",0700);
mkdir("$root/alerts",0700);
$key=random_bytes(32);
$config=['version'=>1,'backup_directory'=>"$root/copies",'alert_directory'=>"$root/alerts",
    'state_file'=>"$root/state.json",'backup_format'=>'stream-v1','backup_keep'=>1,
    'backup_key_file'=>"$root/key",'tasks'=>[['id'=>'backup','interval_seconds'=>3600,'enabled'=>true]]];
function insist(bool $condition,string $label):void{
    if(!$condition) throw new RuntimeException($label);
}
function tickCli(string $root,bool $fail):array{
    $env=getenv();
    $env['AIVISIORY_OPERATIONS_SCHEDULE_ENABLED']='YES';
    if($fail)$env['AIVISIORY_DSN']='invalid:deliberate-local-failure';
    $p=proc_open([PHP_BINARY,'scripts/operations_schedule.php',"--config=$root/config.json",'--once'],
        [['pipe','r'],['pipe','w'],['pipe','w']],$pipes,dirname(__DIR__,2),$env);
    fclose($pipes[0]);
    $out=stream_get_contents($pipes[1]);fclose($pipes[1]);
    $err=stream_get_contents($pipes[2]);fclose($pipes[2]);
    insist(proc_close($p)===($fail?1:0)&&$err==='','scheduler exit');
    return json_decode($out,true,32,JSON_THROW_ON_ERROR);
}
try{
    foreach(['key'=>base64_encode($key),'config.json'=>json_encode($config)] as $name=>$body){
        file_put_contents("$root/$name",$body);
        chmod("$root/$name",0600);
    }
    insist(tickCli($root,true)['state']==='ATTENTION','silent failure');
    $state=json_decode(file_get_contents("$root/state.json"),true);
    insist($state['tasks']['backup']['notification']['type']==='BACKUP_FAILED','failure alert');
    insist(tickCli($root,false)['runs']===[],'premature retry');
    $state['tasks']['backup']['next_at']=0;
    file_put_contents("$root/state.json",json_encode($state));
    insist(tickCli($root,false)['state']==='OK','retry');
    $entry=json_decode(file_get_contents("$root/state.json"),true)['tasks']['backup'];
    insist($entry['notification']['type']==='BACKUP_RECOVERED'&&$entry['result']['verified']===true,'recovery alert');
    insist(StreamBackupRotation::verifyDirectory("$root/copies",$key)['ok'],'archive verification');
    insist(tickCli($root,false)['runs']===[]&&count(glob("$root/copies/*.aivs"))===1,'duplicate snapshot');
    echo "PASS scheduled backup, failure, retry, authenticated snapshot, recovery notification and no duplicate\n";
}finally{
    foreach(['copies','alerts'] as $dir){
        foreach(glob("$root/$dir/*") as $path)unlink($path);
        rmdir("$root/$dir");
    }
    foreach(glob("$root/*") as $path)unlink($path);
    rmdir($root);
}
