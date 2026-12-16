<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
use AIVisiory\ServiceWorkbench\{BatchImport as B,LargeDataset as D,NativeBatchImport as N};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();$db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];$n=0;$old=getenv('AIVISIORY_PILOT_LIMITS');$oldLarge=getenv('AIVISIORY_LARGE_DATASET_ENABLED');putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
function plCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function plReject(callable $fn):void{try{$fn();throw new LogicException('over limit accepted');}catch(InvalidArgumentException $e){plCheck($e->getMessage()==='PILOT_ROW_LIMIT','exact pilot rejection');}}
function plRows(int $start,int $count=500):array{$rows=[];for($i=$start;$i<$start+$count;$i++)$rows[]=['date'=>'2026-10-20','query'=>'pilot-'.$i,'url'=>'https://example.org/'.$i,'clicks'=>1,'impressions'=>2,'position'=>3];return $rows;}
function plSnapshot(PDO $db,string $kind,string $id):string{
 $h=hash_init('sha256');$tables=$kind==='batch'?['service_import_sessions'=>'id','service_import_chunks'=>'session_id','service_import_row_keys'=>'session_id']:['large_datasets'=>'id','large_dataset_chunks'=>'dataset_id','large_dataset_rows'=>'dataset_id'];
 foreach($tables as $table=>$field){$q=$db->prepare("SELECT * FROM $table WHERE $field=? ORDER BY 1,2");$q->execute([$id]);while($r=$q->fetch(PDO::FETCH_ASSOC))hash_update($h,serialize($r));}return hash_final($h);
}
try{
 $meta=['start'=>'2026-10-01','end'=>'2026-10-31'];
 foreach(['batch','large'] as $kind){
  $create=static fn()=> $kind==='batch'?B::create($db,$t,$u,$p,'gsc',$meta,bin2hex(random_bytes(16))):D::create($db,$t,$u,$p,'gsc',$meta,str_repeat('a',64),bin2hex(random_bytes(16)));
  $append=static fn(string $id,int $seq,array $rows)=>$kind==='batch'?B::append($db,$t,$u,$p,$id,$seq,['rows'=>$rows]):D::append($db,$t,$u,$p,$id,$seq,$rows);
  $finish=static fn(string $id,int $rows,int $chunks)=>$kind==='batch'?B::finish($db,$t,$u,$p,$id,$rows,$chunks):D::finish($db,$t,$u,$p,$id,$rows,$chunks,str_repeat('a',64));
  putenv('AIVISIORY_PILOT_LIMITS=YES');$s=$create();$id=$s['id'];for($i=0;$i<20;$i++)$s=$append($id,$i,plRows($i*500));plCheck($s['rows']===10000,'exact boundary accepted '.$kind);$before=plSnapshot($db,$kind,$id);
  plReject(fn()=>$append($id,20,plRows(10000,1)));plCheck(plSnapshot($db,$kind,$id)===$before,'over-limit append has no persisted changes '.$kind);
  $replay=$append($id,19,plRows(9500));plCheck($replay['replayed']&&$replay['rows']===10000,'committed boundary chunk replay '.$kind);
  $done=$finish($id,10000,20);plCheck($done['state']==='COMPLETED','boundary finish '.$kind);$again=$finish($id,10000,20);plCheck($again['state']==='COMPLETED','completed finish replay '.$kind);
  if($kind==='large') {
   plCheck(!$done['replayed'] && $again['replayed'],'large finish distinguishes replay');
   try{$finish($id,9999,20);throw new RuntimeException('BAD_REPLAY_ACCEPTED');}
   catch(DomainException $e){plCheck($e->getMessage()==='LARGE_COMPLETION_MISMATCH','mismatched replay refused');}
  }
  putenv('AIVISIORY_PILOT_LIMITS=NO');$s=$create();$legacy=$s['id'];for($i=0;$i<20;$i++)$append($legacy,$i,plRows($i*500));$s=$append($legacy,20,plRows(10000,1));plCheck($s['rows']===10001,'off preserves technical capacity '.$kind);$before=plSnapshot($db,$kind,$legacy);
  putenv('AIVISIORY_PILOT_LIMITS=YES');plReject(fn()=>$finish($legacy,10001,21));plCheck(plSnapshot($db,$kind,$legacy)===$before,'legacy over-limit finish leaves state unchanged '.$kind);
  $table=$kind==='batch'?'service_import_sessions':'large_datasets';$count=$db->prepare("SELECT COUNT(*) FROM $table WHERE tenant_id=?");$count->execute([$t]);$beforeCount=(int)$count->fetchColumn();
  $cases=json_decode(file_get_contents(__DIR__.'/../fixtures/p1_input_modes_20261106/extra.json'),true,64,JSON_THROW_ON_ERROR)['cases'];
  foreach(['gsc','ga4'] as $service){
   $header=$cases[$service.'/native_envelope']['input'];$header['response']['rows']=[];$header['response']['rowCount']=10001;putenv('AIVISIORY_PILOT_LIMITS=NO');$described=N::describe($service,$header,10001);$native=$header['period']+['native'=>['header'=>$header,'rows'=>10001]];if($service==='ga4')$native['currency']=$described['currency'];putenv('AIVISIORY_PILOT_LIMITS=YES');
   plReject(fn()=>$kind==='batch'?B::create($db,$t,$u,$p,$service,$native,bin2hex(random_bytes(16))):D::create($db,$t,$u,$p,$service,$native,str_repeat('a',64),bin2hex(random_bytes(16))));
   $count->execute([$t]);plCheck((int)$count->fetchColumn()===$beforeCount,'oversized native manifest creates no session '.$kind.' '.$service);
  }
 }
 putenv('AIVISIORY_PILOT_LIMITS=broken');$q=$db->prepare('SELECT COUNT(*) FROM service_import_sessions WHERE tenant_id=?');$q->execute([$t]);$before=(int)$q->fetchColumn();
 try{B::create($db,$t,$u,$p,'gsc',$meta,bin2hex(random_bytes(16)));throw new LogicException('bad config accepted');}catch(RuntimeException $e){plCheck($e->getMessage()==='PILOT_LIMITS_CONFIGURATION','bad config rejected before create');}$q->execute([$t]);plCheck((int)$q->fetchColumn()===$before,'bad config creates no session');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Actual disposable MySQL: batch/large 10000 boundary, rollback, replay, finish, legacy >10000 and disabled capacity; own data removed']).PHP_EOL;
}finally{
 putenv($old===false?'AIVISIORY_PILOT_LIMITS':'AIVISIORY_PILOT_LIMITS='.$old);putenv($oldLarge===false?'AIVISIORY_LARGE_DATASET_ENABLED':'AIVISIORY_LARGE_DATASET_ENABLED='.$oldLarge);
 if($db->inTransaction())$db->rollBack();$db->prepare('DELETE FROM service_import_sessions WHERE tenant_id=?')->execute([$t]);$db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$t]);$f->cleanup();
}
