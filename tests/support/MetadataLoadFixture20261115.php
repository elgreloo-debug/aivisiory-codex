<?php
declare(strict_types=1);
require_once __DIR__.'/LargeDatasetFixture.php';
$path='/tmp/aivisiory-metadata-load-20261115.json';$action=$argv[1]??'';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
if($action==='create'){
 if(file_exists($path)||is_link($path))throw new RuntimeException('FIXTURE_EXISTS');$f=new LargeDatasetFixture();$url=null;
 try{$f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$f->projects[0],'https://large.example/a',hash('sha256','https://large.example/a',true)]);$url=(int)$f->db->lastInsertId();$state=['tenant'=>$f->tenant,'user'=>$f->user,'other'=>$f->other,'projects'=>$f->projects,'url_id'=>$url];$file=fopen($path,'xb');if(!$file)throw new RuntimeException('PRIVATE_FIXTURE_WRITE_FAILED');chmod($path,0600);fwrite($file,json_encode($state,JSON_THROW_ON_ERROR));fclose($file);echo "CREATED\n";}
 catch(Throwable $e){if($url)$f->db->prepare('DELETE FROM project_urls WHERE id=?')->execute([$url]);$f->cleanup();throw $e;}exit;
}
$s=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);$db=AIVisiory\Infrastructure\Db::connect();
if($action==='count'){$q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');$q->execute([$s['projects'][0]]);echo $q->fetchColumn();exit;}
if($action==='cleanup'){foreach($s['projects'] as $project)foreach(['service_alerts','service_runs','project_urls'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);$f=(new ReflectionClass(LargeDatasetFixture::class))->newInstanceWithoutConstructor();$f->db=$db;$f->tenant=$s['tenant'];$f->user=$s['user'];$f->other=$s['other'];$f->projects=$s['projects'];$f->cleanup();unlink($path);echo "CLEANED\n";exit;}
throw new RuntimeException('UNKNOWN_FIXTURE_ACTION');
