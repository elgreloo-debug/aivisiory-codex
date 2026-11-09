<?php
declare(strict_types=1);
require_once __DIR__.'/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\ServiceWorkbench\Store;
$path='/tmp/aivisiory-html-race-private.json';$action=$argv[1]??'';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
if($action==='create'){
 if(file_exists($path))throw new RuntimeException('FIXTURE_EXISTS');$f=new LargeDatasetFixture();$url='https://large.example/a';$f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$f->projects[0],$url,hash('sha256',$url,true)]);$urlId=(int)$f->db->lastInsertId();$sessions=[];
 for($i=0;$i<4;$i++){session_id(bin2hex(random_bytes(16)));session_start(AIVisiory\Security\Security::sessionOptions(false));$_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];$sessions[]=['id'=>session_id(),'csrf'=>$_SESSION['csrf']];session_write_close();}
 $s=['tenant'=>$f->tenant,'user'=>$f->user,'other'=>$f->other,'projects'=>$f->projects,'url_id'=>$urlId,'sessions'=>$sessions];file_put_contents($path,json_encode($s));chmod($path,0600);echo "CREATED\n";exit;
}
$s=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);$db=AIVisiory\Infrastructure\Db::connect();$p=$s['projects'][0];
if($action==='hold'){$db->beginTransaction();AIVisiory\Security\Security::lockProjectAccess($db,$s['tenant'],$s['user'],$p);echo "LOCKED\n";flush();fgets(STDIN);if(($argv[2]??'')==='revoke')$db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$s['user']]);$db->commit();exit;}
if($action==='restore'){$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$s['user']]);exit;}
if($action==='count'){$q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');$q->execute([$p]);echo $q->fetchColumn();exit;}
if($action==='fill'){$q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');$q->execute([$p]);for($i=(int)$q->fetchColumn();$i<59;$i++)Store::save($db,$s['tenant'],$s['user'],$p,'metadata',['html'=>'<html><head><title>Atlas</title></head><body>Atlas</body></html>'],bin2hex(random_bytes(16)),'en',$s['url_id']);echo "FILLED59\n";exit;}
if($action==='cleanup'){
 foreach($s['projects'] as $project)foreach(['service_alerts','service_runs','project_urls'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);
 $f=(new ReflectionClass(LargeDatasetFixture::class))->newInstanceWithoutConstructor();$f->db=$db;$f->tenant=$s['tenant'];$f->user=$s['user'];$f->other=$s['other'];$f->projects=$s['projects'];$f->cleanup();
 foreach($s['sessions'] as $session){$file=(session_save_path()?:sys_get_temp_dir()).'/sess_'.$session['id'];if(is_file($file))unlink($file);}unlink($path);echo "CLEANED\n";
}
