<?php
declare(strict_types=1);
require_once __DIR__.'/LargeDatasetFixture.php';require_once __DIR__.'/../../src/Security.php';
use AIVisiory\ServiceWorkbench\LargeDataset as D;
$path=getenv('AIVISIORY_BROWSER_FIXTURE_PATH')?:'/tmp/aivisiory-browser-upload-fixture.json';if(!preg_match('~^/tmp/aivisiory-browser-upload-[a-z0-9-]+\.json$~D',$path)||is_link($path))throw new RuntimeException('INVALID_FIXTURE_PATH');$action=$argv[1]??'';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
if($action==='create'){
 if(file_exists($path))throw new RuntimeException('FIXTURE_ALREADY_EXISTS');$f=new LargeDatasetFixture();
 session_start(AIVisiory\Security\Security::sessionOptions(false));$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];$sid=session_id();session_write_close();
 $state=['tenant'=>$f->tenant,'user'=>$f->user,'other'=>$f->other,'projects'=>$f->projects,'session'=>$sid];file_put_contents($path,json_encode($state));chmod($path,0600);echo json_encode($state);exit;
}
$state=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);$db=AIVisiory\Infrastructure\Db::connect();
if($action==='cleanup'){$f=(new ReflectionClass(LargeDatasetFixture::class))->newInstanceWithoutConstructor();$f->db=$db;$f->tenant=$state['tenant'];$f->user=$state['user'];$f->other=$state['other'];$f->projects=$state['projects'];$f->cleanup();$session=session_save_path()?:sys_get_temp_dir();$file=$session.'/sess_'.$state['session'];if(is_file($file))unlink($file);unlink($path);echo '{"cleaned":true}';exit;}
$q=$db->prepare('SELECT id FROM large_datasets WHERE user_id=? ORDER BY created_at DESC,id DESC');$q->execute([$state['user']]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);$result=[];
foreach($ids as $id){$s=D::status($db,$state['tenant'],$state['user'],$state['projects'][0],$id);if($s['state']==='COMPLETED'){$s=D::summary($db,$state['tenant'],$state['user'],$state['projects'][0],$id);$s['factor_values']=D::factors($db,$state['tenant'],$state['user'],$state['projects'][0],$id)['factors'];}$result[]=$s;}echo json_encode($result);
