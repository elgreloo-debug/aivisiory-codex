<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../../src/Seo/PageCheckHistory.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Seo\{PageReportPipeline,PageCheckHistory};
$dsn=(string)getenv('AIVISIORY_DSN');
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||
 !preg_match('/^mysql:host=(?:mysql|127\.0\.0\.1);port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',$dsn))exit(77);
$db=Db::connect();$tag=bin2hex(random_bytes(8));$tenant=$project=$user=$urlId=0;$rows=[];
try{
 $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['DEMO factor persistence '.$tag]);$tenant=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO users(email) VALUES(?)')->execute(['demo-factor-'.$tag.'@example.invalid']);$user=(int)$db->lastInsertId();
 $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$tenant,$user]);
 $host='demo-'.$tag.'.example.invalid';$url='https://'.$host.'/a';
 $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenant,$host]);$project=(int)$db->lastInsertId();
 $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenant,$project,$user]);
 $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$tenant,$project,$url,hash('sha256',$url,true)]);$urlId=(int)$db->lastInsertId();
 $html='<!doctype html><html lang="en"><head><title>DEMO isolated page for factor persistence</title><meta name="description" content="DEMO supplied markup; no external facts or user data."><meta name="robots" content="noindex"><link rel="canonical" href="'.$url.'"></head><body><main><h1>DEMO analysis</h1><p>Evidence comes from this controlled fixture, never a live website observation.</p><img src="x.png"><a href="/b">Related document</a></main></body></html>';
 $ids=[];
 foreach([404,null,200] as $code){
  $capture=$code===null?null:['source'=>'HTTP_CAPTURE','observed_at'=>'2026-01-03T09:00:00Z','responses'=>[['status'=>$code,'url'=>$url]]];
  $report=PageReportPipeline::analyze($html,$url,$code??200,$capture);
  $ids[]=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$report);
 }
 require_once __DIR__.'/../../src/Security.php';
 session_start(\AIVisiory\Security\Security::sessionOptions(false));
 $_SESSION=['tenant_id'=>$tenant,'user_id'=>$user,'credentials_version'=>(int)$db->query("SELECT credentials_version FROM users WHERE id=".$user)->fetchColumn(),'authenticated_at'=>time(),'last_seen_at'=>time()];
 $cookie=session_id();session_write_close();
 echo json_encode(compact('cookie','project','urlId','ids')).PHP_EOL;
 fflush(STDOUT);
 fgets(STDIN);
}finally{if($project){$db->prepare('DELETE FROM seo_page_checks WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_memberships WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 if($tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);
 if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
 if($tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}
