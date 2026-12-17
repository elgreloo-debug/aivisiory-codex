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
 require_once __DIR__.'/../../src/Security.php';
 require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
 require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
 require_once __DIR__.'/../../src/ServiceWorkbench/GroqExecutionPresentation.php';
 require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
 $out=$argv[1]??'';
 if(!is_dir($out))throw new RuntimeException('TEST_DIRECTORY_REQUIRED');
 $cases=[
  'before'=>'<html><head><meta name="robots" content="noindex"><link rel="next" href="/1"><link rel="next" href="/2"></head><body><h1></h1><h4>Test</h4><img src="http://example.invalid/a.png"></body></html>',
  'after'=>'<html lang="en"><head><title>Test</title><meta name="description" content="Info"><link rel="canonical" href="'.$url.'"><link rel="next" href="/b"></head><body><h1>Test</h1><h2>Help</h2></body></html>'
 ];
 $expected=['B01'=>['title_count',0,1],'B02'=>['description_count',0,1],'B03'=>['empty_h1_count',1,0],
  'B04'=>['heading_level_jumps',1,0],'A03'=>['meta_noindex',true,false],'A07'=>['canonical_link_count',0,1],
  'A11'=>['http_on_https_candidates',1,0],'A23'=>['next_count',2,1],'N11'=>['html_lang',null,'en']];
 $ids=[];$results=[];
 foreach($cases as $phase=>$html){
  $input=compact('url','html');
  $key=bin2hex(random_bytes(16));
  $save=static fn()=>\AIVisiory\ServiceWorkbench\Store::save($db,$tenant,$user,$project,'page_seo',$input,$key,'en',$urlId);
  $saved=$save();$again=$save();
  if(!$again['replayed']||$saved['report_id']!==$again['report_id'])throw new LogicException('REPLAY_FAILED');
  $ids[$phase]=$saved['report_id'];
 }
 if($ids['after']===$ids['before'])throw new LogicException('OVERWRITE');
 foreach($ids as $phase=>$id){
  $row=\AIVisiory\ServiceWorkbench\Store::get($db,$tenant,$user,$project,$id);
  $checks=array_column($row['result']['checks'],null,'code');
  $after=$phase==='after';
  foreach($expected as $code=>[$field,$old,$new]){
   $check=$checks[$code];
   if($check['source']!=='HTML_ONLY'||$check['status']!==($after?'OBSERVED':'NEEDS_REVIEW')
    ||!array_key_exists($field,$check['evidence'])||$check['evidence'][$field]!==($after?$new:$old))throw new LogicException($phase.$code);
   $results[$phase][$code]=[$check['status'],$field,$check['evidence'][$field]];
  }
  foreach(['en','ru','uk'] as $lang){
   file_put_contents("$out/$phase-$lang.html",\AIVisiory\ServiceWorkbench\View::render($row,$lang));
   file_put_contents("$out/$phase-$lang.pdf",\AIVisiory\ServiceWorkbench\Pdf::render($row,$lang));
  }
 }
 $db->prepare('UPDATE project_memberships SET revoked_at=NOW() WHERE project_id=?')->execute([$project]);
 try{
  \AIVisiory\ServiceWorkbench\Store::get($db,$tenant,$user,$project,$ids['before']);
  throw new LogicException('REVOKED_ACCESS');
 }catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
 echo json_encode($results,JSON_THROW_ON_ERROR);
}finally{
 if($project){
  $db->prepare('DELETE FROM seo_jobs WHERE project_id=?')->execute([$project]);
  $db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM seo_page_checks WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_memberships WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 if($tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);
 if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
 if($tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}
