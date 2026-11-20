<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\Store;
use AIVisiory\ServiceWorkbench\Pdf;
$f=new LargeDatasetFixture();$db=$f->db;$n=0;
function aclAssert(bool $ok,string $message):void{global $n;if(!$ok)throw new RuntimeException('P05 ACL '.$message);$n++;}
function aclDenied(callable $call,string $message):void{
 try{$call();throw new LogicException('P05 ACL unexpectedly allowed '.$message);}
 catch(RuntimeException $e){aclAssert(in_array($e->getMessage(),['FORBIDDEN','LOCAL_REPORT_NOT_FOUND'],true),$message.': '.$e->getMessage());}
}
try{
 $p=$f->projects[0];$otherProject=$f->projects[1];
 $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
 $requestKey=bin2hex(random_bytes(16));
 $saved=Store::save($db,$f->tenant,$f->user,$p,'decline_detection',$data,$requestKey);
 $id=$saved['report_id'];$original=Store::get($db,$f->tenant,$f->user,$p,$id);
 aclAssert($original['result']['service']==='decline_detection','owner report readable');
 $originalPdf=Pdf::render($original,'en');
 aclAssert(str_starts_with($originalPdf,'%PDF-'),'owner persisted PDF render');
 // The PDF renderer accepts an already-authorized report; unauthorized callers
 // must be denied by Store::get before any report bytes are exposed.
 aclDenied(fn()=>Pdf::render(Store::get($db,$f->tenant,$f->other,$p,$id),'en'),'other member cannot export owner PDF');
 aclDenied(fn()=>Pdf::render(Store::get($db,$f->tenant,$f->user,$otherProject,$id),'en'),'cross-project PDF export');
 $replay=Store::save($db,$f->tenant,$f->user,$p,'decline_detection',$data,$requestKey);
 aclAssert($replay['replayed']===true&&$replay['report_id']===$id,'same input and key replays original report');
 $altered=$data;$altered['history'][1]['value']=79;
 try{Store::save($db,$f->tenant,$f->user,$p,'decline_detection',$altered,$requestKey);throw new LogicException('CONFLICT_ACCEPTED');}
 catch(DomainException $e){aclAssert($e->getMessage()==='IDEMPOTENCY_CONFLICT','changed input with same key rejected');}
 aclAssert(!$db->inTransaction(),'idempotency conflict rolled back');
 aclAssert(Store::page($db,$f->tenant,$f->user,$p)['total']===1,'replay and conflict create no extra reports');

 aclDenied(fn()=>Store::get($db,$f->tenant,$f->other,$p,$id),'other member cannot read owner report');
 aclDenied(fn()=>Store::get($db,$f->tenant,$f->user,$otherProject,$id),'cross-project read');
 $ownPage=Store::page($db,$f->tenant,$f->user,$p,1,'decline_detection');
 aclAssert($ownPage['total']===1&&count($ownPage['items'])===1&&(int)$ownPage['items'][0]['id']===$id,'owner filtered history');
 aclAssert(Store::page($db,$f->tenant,$f->user,$p,1,'all','all','oldest')['total']===1,'owner oldest sort');
 aclAssert(Store::page($db,$f->tenant,$f->user,$p,1,'all','all','most_issues')['total']===1,'owner issue sort');
 aclAssert(Store::page($db,$f->tenant,$f->user,$p,1,'all','all','newest',(string)$id)['total']===1,'owner report id search');
 aclAssert(Store::page($db,$f->tenant,$f->user,$p,1,'all','all','newest','nonexistent')['total']===0,'non-numeric search no leak');
 try{Store::page($db,$f->tenant,$f->user,$p,0);throw new LogicException('INVALID_PAGE_ACCEPTED');}
 catch(InvalidArgumentException $e){aclAssert($e->getMessage()==='INVALID_FILTER','invalid page rejected');}
 $otherUserKey=bin2hex(random_bytes(16));
 $otherUserSave=Store::save($db,$f->tenant,$f->other,$p,'decline_detection',$data,$otherUserKey);
 aclAssert($otherUserSave['replayed']===false,'other member may create own report');
 aclDenied(fn()=>Store::get($db,$f->tenant,$f->user,$p,$otherUserSave['report_id']),'owner cannot read other member report');
 aclAssert(Store::page($db,$f->tenant,$f->other,$p)['total']===1,'other member sees only own report');
 aclAssert(Store::page($db,$f->tenant,$f->user,$p)['total']===1,'owner cannot list other member report');
 $crossProjectKey=bin2hex(random_bytes(16));
 $crossProjectSave=Store::save($db,$f->tenant,$f->user,$otherProject,'decline_detection',$data,$crossProjectKey);
 aclAssert($crossProjectSave['replayed']===false,'same member may create other project report');
 aclDenied(fn()=>Store::get($db,$f->tenant,$f->user,$p,$crossProjectSave['report_id']),'other project report cannot be fetched in first project');
 aclAssert(Store::page($db,$f->tenant,$f->user,$otherProject)['total']===1,'second project history contains own second project report');
 aclAssert(Store::page($db,$f->tenant,$f->user,$p)['total']===1,'first project history excludes second project report');
 $db->prepare('DELETE FROM service_runs WHERE id=? AND tenant_id=?')->execute([$crossProjectSave['report_id'],$f->tenant]);

 $db->prepare('DELETE FROM service_runs WHERE id=? AND tenant_id=?')->execute([$otherUserSave['report_id'],$f->tenant]);
 aclAssert(Store::page($db,$f->tenant,$f->other,$p)['total']===0,'other member history empty');
 aclAssert(Store::page($db,$f->tenant,$f->user,$otherProject)['total']===0,'other project history empty');
 $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$f->tenant,$p,$f->user]);
 try{
  aclDenied(fn()=>Store::get($db,$f->tenant,$f->user,$p,$id),'revoked project report read');
  aclDenied(fn()=>Pdf::render(Store::get($db,$f->tenant,$f->user,$p,$id),'en'),'revoked project PDF export');
  aclDenied(fn()=>Store::page($db,$f->tenant,$f->user,$p),'revoked project history');
  aclDenied(fn()=>Store::save($db,$f->tenant,$f->user,$p,'decline_detection',$data,bin2hex(random_bytes(16))),'revoked project new save');
 }finally{$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$f->tenant,$p,$f->user]);}
 $db->prepare('UPDATE tenant_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND user_id=?')->execute([$f->tenant,$f->user]);
 try{
  aclDenied(fn()=>Store::get($db,$f->tenant,$f->user,$p,$id),'revoked tenant report read');
  aclDenied(fn()=>Pdf::render(Store::get($db,$f->tenant,$f->user,$p,$id),'en'),'revoked tenant PDF export');
  aclDenied(fn()=>Store::page($db,$f->tenant,$f->user,$p),'revoked tenant history');
  aclDenied(fn()=>Store::save($db,$f->tenant,$f->user,$p,'decline_detection',$data,bin2hex(random_bytes(16))),'revoked tenant new save');
 }finally{$db->prepare('UPDATE tenant_memberships SET revoked_at=NULL WHERE tenant_id=? AND user_id=?')->execute([$f->tenant,$f->user]);}
 aclAssert(Store::get($db,$f->tenant,$f->user,$p,$id)===$original,'report unchanged after denied access');
 aclAssert(Pdf::render(Store::get($db,$f->tenant,$f->user,$p,$id),'en')===$originalPdf,'authorized PDF unchanged after revoked access attempts');
 aclAssert(!$db->inTransaction(),'denied saves rollback transaction');
 echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Real disposable MySQL P05 report owner isolation, cross-project isolation, revoked project access, history, rollback; not all ACL roles']).PHP_EOL;
}finally{
 if($db->inTransaction())$db->rollBack();
 $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
 $f->cleanup();
}
