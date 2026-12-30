<?php
declare(strict_types=1);

require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Operations/StreamSnapshot.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';

use AIVisiory\Operations\StreamSnapshot;
use AIVisiory\ServiceWorkbench\Store;

$dsn=(string)getenv('AIVISIORY_DSN');
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||getenv('AIVISIORY_STREAM_RESTORE_DRILL')!=='YES'
    ||!preg_match('/^mysql:host=127\.0\.0\.1;port=[0-9]+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',$dsn))exit(77);

$targetSchema=$argv[1]??('aivisiory_restore_'.bin2hex(random_bytes(6)));
if(!preg_match('/^aivisiory_restore_[0-9a-f]{12}$/D',$targetSchema))exit(77);
$fixture=new LargeDatasetFixture();
$db=$fixture->db;
$project=$fixture->projects[0];
$schema=$targetSchema;
$dir=sys_get_temp_dir().'/p05-restore-'.bin2hex(random_bytes(8));
$archive=$dir.'/snapshot.aivs';
$restored=false;
$checks=[];
$expect=static function(bool $ok,string $label)use(&$checks):void{
    if(!$ok)throw new RuntimeException($label);
    $checks[]=$label;
};
$connect=static fn(string $name):PDO=>new PDO(
    str_replace('dbname=aivisiory_integration_test;','dbname='.$name.';',$dsn),
    getenv('AIVISIORY_DB_USER')?:'',
    getenv('AIVISIORY_DB_PASSWORD')?:'',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
);

try{
    if(!mkdir($dir,0700))throw new RuntimeException('CREATE_TEST_DIRECTORY');
    $history=[];
    $date=new DateTimeImmutable('2024-01-01',new DateTimeZone('UTC'));
    $value=9007199254740991;
    for($i=0;$i<365;$i++){
        $history[]=['date'=>$date->format('Y-m-d'),'value'=>$value];
        $date=$date->modify('+1 day');
        $value=$value>0?intdiv($value,2):9007199254740991;
    }
    $data=['history'=>$history,'content_context'=>[
        'page_url'=>'https://example.com/'.str_repeat('a',2028),
        'metric'=>'clicks','unit'=>'count','timezone'=>'UTC','period'=>'day','complete'=>true,'source'=>'USER_DECLARED',
    ]];
    $requestKey=bin2hex(random_bytes(16));
    $id=Store::save($db,$fixture->tenant,$fixture->user,$project,'decline_detection',$data,$requestKey,'ru')['report_id'];
    $before=Store::get($db,$fixture->tenant,$fixture->user,$project,$id);
    $row=$db->prepare('SELECT OCTET_LENGTH(report_json), SHA2(CAST(report_json AS CHAR),256) FROM service_runs WHERE id=?');
    $row->execute([$id]);
    [$reportBytes,$digest]=$row->fetch(PDO::FETCH_NUM);
    $expect($reportBytes>4194304&&$before['result']['metrics']['alerts']===358,'maximum P05 fixture');
    $row->closeCursor();

    $key=random_bytes(32);
    $start=hrtime(true);
    $backup=StreamSnapshot::export($db,$archive,$key);
    $expect($backup['verified']&&$backup['encrypted'],'authenticated export');
    $exists=$db->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
    try{
        StreamSnapshot::restore($db,$connect,$schema,$archive,random_bytes(32));
        throw new LogicException('wrong key was accepted');
    }catch(DomainException $error){
        $exists->execute([$schema]);
        $expect($error->getMessage()==='BACKUP_AUTHENTICATION_FAILED'&&(int)$exists->fetchColumn()===0,'wrong key creates no schema');
    }
    try{
        StreamSnapshot::restore($db,static fn(string $name):PDO=>$db,$schema,$archive,$key);
        throw new LogicException('wrong connection was accepted');
    }catch(DomainException $error){
        $exists->execute([$schema]);
        $expect($error->getMessage()==='RESTORE_SCOPE_MISMATCH'&&(int)$exists->fetchColumn()===0,'failed restore rolls back its target schema');
    }
    $later=Store::save($db,$fixture->tenant,$fixture->user,$project,'decline_detection',$data,bin2hex(random_bytes(16)),'ru')['report_id'];
    $restore=StreamSnapshot::restore($db,$connect,$schema,$archive,$key);
    $restored=true;
    $target=$connect($schema);
    $expect($restore['row_content_verified'],'restored row digests');
    $expect(Store::get($target,$fixture->tenant,$fixture->user,$project,$id)===$before,'owner reads identical P05 report');
    $again=Store::save($target,$fixture->tenant,$fixture->user,$project,'decline_detection',$data,$requestKey,'ru');
    $expect($again['replayed']&&$again['report_id']===$id,'restored request key is idempotent');
    $lookup=$target->prepare('SELECT COUNT(*) FROM service_runs WHERE id=?');
    $lookup->execute([$later]);
    $expect((int)$lookup->fetchColumn()===0&&Store::get($db,$fixture->tenant,$fixture->user,$project,$later)['id']===$later,'snapshot excludes later report and source still has it');
    $row->execute([$id]);
    $expect($row->fetch(PDO::FETCH_NUM)[1]===$digest,'original report unchanged');
    echo json_encode(['status'=>'PASS','checks'=>$checks,'report_bytes'=>(int)$reportBytes,'archive_bytes'=>$backup['bytes'],
        'tables'=>$restore['tables'],'elapsed_ms'=>round((hrtime(true)-$start)/1e6),
        'scope'=>'Disposable encrypted full-schema backup, isolated restore and return to snapshot state'],JSON_THROW_ON_ERROR).PHP_EOL;
}finally{
    if($restored)$db->exec('DROP DATABASE `'.$schema.'`');
    if(is_file($archive))unlink($archive);
    if(is_dir($dir))rmdir($dir);
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$fixture->tenant]);
    $fixture->cleanup();
}
