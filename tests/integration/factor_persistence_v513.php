<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../../src/Seo/PageCheckHistory.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Seo\{PageReportPipeline,PageCheckHistory};
$dsn=(string)getenv('AIVISIORY_DSN');
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains($dsn,'dbname=aivisiory_integration_test;'))exit(77);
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
 $report=PageReportPipeline::analyze($html,$url);$report['fixture_provenance']='DEMO';
 $id=PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$report);$stored=PageCheckHistory::reportById($db,$tenant,$project,$urlId,$id)['report'];
 foreach($report['canonical_factor_report']['factors'] as $fid=>$factor){
  if($stored['canonical_factor_report']['factors'][$fid]!=$factor)throw new RuntimeException('FACTOR_ROUNDTRIP_'.$fid);
  $rows[]=['factor_id'=>$fid,'measurement_status'=>$factor['status'],'source'=>$factor['source'],'evidence'=>$factor['evidence'],'limitation'=>$factor['limitation'],'recommendation'=>$factor['recommendation'],'persistence'=>'PASS','full_factor_acceptance'=>'NOT_RUN'];
 }
 $wrong=$report;$wrong['url']='https://'.$host.'/wrong';
 try{PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$wrong);throw new LogicException('WRONG_URL_ACCEPTED');}catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
 $tooLarge=$report;$tooLarge['demo_padding']=str_repeat('x',PageCheckHistory::MAX_REPORT_BYTES);
 try{PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$tooLarge);throw new LogicException('OVERSIZED_REPORT_ACCEPTED');}catch(RuntimeException $e){if($e->getMessage()!=='REPORT_TOO_LARGE')throw $e;}
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$tenant,$project,$user]);
 try{PageCheckHistory::save($db,$tenant,$project,$urlId,$user,$report);throw new LogicException('REVOKED_MEMBER_ACCEPTED');}catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
 $output=['scope'=>'DEMO real PHP analyzer + MySQL roundtrip for 349 entries; NOT full factor E2E acceptance','report_bytes'=>strlen(json_encode($report)),'checks'=>['canonical_rows_preserved'=>count($rows)===349,'wrong_url_rejected'=>true,'oversize_rejected'=>true,'revoked_writer_rejected'=>true],'factors'=>$rows];
 $out=__DIR__.'/../../verification/v513';if(!is_dir($out))mkdir($out,0775,true);file_put_contents($out.'/factor-runtime-roundtrip.json',json_encode($output,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));echo json_encode(['rows'=>count($rows),'report_bytes'=>$output['report_bytes'],'status'=>'PASS_BOUNDED_PERSISTENCE_NOT_FULL_ACCEPTANCE'])."\n";
}finally{
 if($project){$db->prepare('DELETE FROM seo_page_checks WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_memberships WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 if($tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);
 if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
 if($tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}
