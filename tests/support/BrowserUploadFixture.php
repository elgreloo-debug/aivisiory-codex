<?php
declare(strict_types=1);
require_once __DIR__.'/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Auth.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Auth\Auth;

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIVISIORY_ENV')!=='test')exit(77);
$path=(string)getenv('AIVISIORY_BROWSER_FIXTURE_PATH');
if(!preg_match('~^/tmp/aivisiory-browser-upload-[a-z0-9-]+\.json$~D',$path)||is_link($path))exit(2);
$db=Db::connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
umask(0077);
if(($argv[1]??'')==='create'){
    $handle=fopen($path,'xb');
    if(!$handle)exit(2);
    try{
        $f=new LargeDatasetFixture();
        if(!session_start())throw new RuntimeException('SESSION_UNAVAILABLE');
        Auth::establish(['user_id'=>$f->user,'tenant_id'=>$f->tenant]);
        $ids=['tenant'=>$f->tenant,'user'=>$f->user,'other'=>$f->other,'projects'=>$f->projects,'session'=>session_id()];
        session_write_close();
        $json=json_encode($ids,JSON_THROW_ON_ERROR);
        if(fwrite($handle,$json)!==strlen($json))throw new RuntimeException('FIXTURE_WRITE_FAILED');
        fclose($handle);
        echo $json;
    }catch(Throwable $e){
        if(isset($f))$f->cleanup();
        unlink($path);
        throw $e;
    }
    exit;
}
if(($argv[1]??'')!=='cleanup'||!is_file($path)||fileowner($path)!==posix_geteuid()||(fileperms($path)&0777)!==0600)exit(2);
$ids=json_decode(file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
session_id($ids['session']);
if(!session_start()||($_SESSION['user_id']??null)!==$ids['user']||($_SESSION['tenant_id']??null)!==$ids['tenant'])exit(2);
session_destroy();
$f=(new ReflectionClass(LargeDatasetFixture::class))->newInstanceWithoutConstructor();
$f->db=$db;
foreach(['tenant','user','other','projects'] as $field)$f->$field=$ids[$field];
$f->cleanup();
unlink($path);
echo '{"cleanup":true}';
