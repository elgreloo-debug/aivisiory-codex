<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Store,ReportComparison};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$n=0;
function dipCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
try{
 foreach(['en','ru','uk','ua'] as $lang){
  $data=['history'=>[['date'=>'2026-10-01','value'=>100],['date'=>'2026-10-02','value'=>80]]];$key=bin2hex(random_bytes(16));$args=[$db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,$key,$lang];$saved=Store::save(...$args);$id=$saved['report_id'];$get=static fn()=>Store::get($db,$f->tenant,$f->user,$f->projects[0],$id);$r=$get();
  dipCheck($r['result']['version']==='decline-safe-integers-20261113'&&$r['result']['metrics']['alerts']===1,'new method saved '.$lang);dipCheck(Store::save(...$args)['replayed']&&$get()===$r,'immutable same-method replay '.$lang);
  $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=?');$q->execute([$f->tenant]);$count=(int)$q->fetchColumn();$bad=$data;$bad['history'][0]['value']=9007199254740993;$bad['history'][1]['value']=7205759403792794;
  try{Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$bad,bin2hex(random_bytes(16)),$lang);throw new LogicException('bad data saved');}catch(InvalidArgumentException $e){dipCheck($e->getMessage()==='INVALID_NUMERIC_METRIC','unsafe input rejected '.$lang);}$q->execute([$f->tenant]);dipCheck((int)$q->fetchColumn()===$count&&!$db->inTransaction(),'atomic invalid save '.$lang);
  // Explicitly synthetic old-version record, never a migration of user reports.
  $legacy=$r['result'];$old='decline-decimal-threshold-20261110';$legacy['version']=$old;foreach($legacy['recommendations'] as &$rec)$rec['analysis_version']=$old;unset($rec);$hash=hash('sha256',json_encode(['decline_detection',null,null,$data,$lang==='ua'?'uk':$lang,$old],JSON_THROW_ON_ERROR),true);
  $db->prepare('UPDATE service_runs SET report_json=?,analyzer_version=?,input_sha256=? WHERE id=? AND tenant_id=?')->execute([json_encode($legacy,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$old,$hash,$id,$f->tenant]);$before=$get();dipCheck($before['result']['version']===$old,'old saved method readable '.$lang);
  try{Store::save(...$args);throw new LogicException('old request key silently reused');}catch(DomainException $e){dipCheck($e->getMessage()==='IDEMPOTENCY_CONFLICT','method change requires new key '.$lang);}
  dipCheck($get()===$before,'old report remains immutable '.$lang);$new=Store::save($db,$f->tenant,$f->user,$f->projects[0],'decline_detection',$data,bin2hex(random_bytes(16)),$lang);$current=Store::get($db,$f->tenant,$f->user,$f->projects[0],$new['report_id']);dipCheck(ReportComparison::compare($before['result'],$current['result'])['reason']==='IDENTITY_MISMATCH','methods cannot silently compare '.$lang);
 }
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual disposable MySQL: precision rejection atomicity, method version, synthetic legacy read/replay/conflict/comparison EN/RU/UA']).PHP_EOL;
}finally{$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);$f->cleanup();}
