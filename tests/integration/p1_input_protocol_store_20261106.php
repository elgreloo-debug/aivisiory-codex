<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
$f=new LargeDatasetFixture();$db=$f->db;$project=$f->projects[0];$n=0;
function s1(bool $v,string $name):void{global $n;$n++;if(!$v)throw new RuntimeException($name);}
function v1(array $r,string $path):mixed{foreach(explode('.',$path) as $key)$r=$r[$key];return $r;}
try{
 $url='https://example.org/a';$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$f->tenant,$project,$url,hash('sha256',$url,true)]);$uid=(int)$db->lastInsertId();$fixtures=json_decode(file_get_contents(__DIR__.'/../fixtures/p1_input_modes_20261106/extra.json'),true,64,JSON_THROW_ON_ERROR)['cases'];
 $cases=[['mobile',['html'=>'<html><head><meta name="viewport" content="width=device-width"></head><body><h1>Example</h1></body></html>'],['source'=>'USER_SUPPLIED_HTML']],['mobile',['observed_at'=>'2026-10-20T12:00:00Z','viewport_width'=>390,'content_width'=>391],['metrics.horizontal_overflow'=>true]]];
 foreach(['gsc','gsc_queries','ga4'] as $service)foreach(['native_envelope','csv_envelope'] as $mode){$x=$fixtures[$service.'/'.$mode];$cases[]=[$service,$x['input'],$x['expected_paths']];}
 foreach($cases as [$service,$data,$expected]){$key=bin2hex(random_bytes(16));$s=Store::save($db,$f->tenant,$f->user,$project,$service,$data,$key,'en',$uid);$r=Store::get($db,$f->tenant,$f->user,$project,$s['report_id']);foreach($expected as $path=>$v){$actual=v1($r['result'],$path);s1(is_numeric($v)?abs($actual-$v)<1e-10:$actual===$v,'persisted oracle '.$service.' '.$path);}s1(Store::save($db,$f->tenant,$f->user,$project,$service,$data,$key,'en',$uid)['replayed'],'same raw envelope replay');
  try{Store::get($db,$f->tenant,$f->other,$project,$s['report_id']);throw new LogicException('foreign owner read');}catch(RuntimeException $e){s1($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','owner isolated');}
 }
 $native=$fixtures['gsc/native_envelope']['input'];$bad=[['gsc',$native+['html'=>'x'],'SOURCE_ENVELOPE_CONFLICT'],['mobile',['html'=>'<h1>x</h1>','viewport_width'=>390],'MOBILE_BRANCH_CONFLICT'],['gsc',['_csv'=>'date,query','html'=>'x'],'SOURCE_ENVELOPE_CONFLICT']];$secret=$native;$secret['response']['metadata']=['password'=>'synthetic'];$bad[]=['gsc',$secret,'SECRET_FIELD_NOT_ALLOWED'];
 foreach($bad as [$service,$data,$error]){$count=(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$project)->fetchColumn();try{Store::save($db,$f->tenant,$f->user,$project,$service,$data,bin2hex(random_bytes(16)),'en',$uid);throw new LogicException('mixed input saved');}catch(InvalidArgumentException $e){s1($e->getMessage()===$error,'same protocol at persistence boundary');}s1(!$db->inTransaction()&&(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$project)->fetchColumn()===$count,'atomic rejection');}
 echo json_encode(['status'=>'PASS','assertions'=>$n,'stored_modes'=>count($cases),'scope'=>'Own disposable native/CSV/mobile persistence and replay; raw conflict/secret rejection before normalization and storage.']).PHP_EOL;
}finally{if($db->inTransaction())$db->rollBack();$db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM project_urls WHERE project_id=?')->execute([$project]);$f->cleanup();}
