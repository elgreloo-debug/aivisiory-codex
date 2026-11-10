<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/ServiceWorkbench/SavedMetricComparison.php';
use AIVisiory\ServiceWorkbench\{Store,SavedMetricComparison as C};
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
$out=getenv('AIVISIORY_COMPARISON_OUT')?:'';if($out!==''&&(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')||is_file(__DIR__.'/../../'.$out.'/receipt.json')))throw new RuntimeException('INVALID_OR_SEALED_OUTPUT');
$db=AIVisiory\Infrastructure\Db::connect();$tag=bin2hex(random_bytes(8));$tenants=[];$users=[];$projects=[];$count=0;
function ci(bool $ok,string $name):void{global $count;if(!$ok)throw new RuntimeException($name);$count++;}
function denied(callable $fn,string $expected):void{try{$fn();throw new LogicException('unauthorized comparison accepted');}catch(RuntimeException $e){ci($e->getMessage()===$expected,'denied '.$expected);}}
try{
 for($i=0;$i<2;$i++){
  $db->prepare('INSERT INTO tenants(name) VALUES(?)')->execute(['Comparison '.$tag.' '.$i]);$tenants[]=(int)$db->lastInsertId();$db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$tag.'-'.$i.'@example.invalid']);$users[]=(int)$db->lastInsertId();
  $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")->execute([$tenants[$i],$users[$i]]);$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$tenants[$i],'example.org']);$projects[]=(int)$db->lastInsertId();$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$tenants[$i],$projects[$i],$users[$i]]);
 }
 [$t,$otherTenant]=$tenants;[$u,$otherUser]=$users;[$p,$otherProject]=$projects;
 $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'member')")->execute([$t,$otherUser]);$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$p,$otherUser]);
 $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$t,'other.example.org']);$sameTenantProject=(int)$db->lastInsertId();$projects[]=$sameTenantProject;$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')->execute([$t,$sameTenantProject,$u]);
 $f=json_decode(file_get_contents(__DIR__.'/../fixtures/dataset_comparison_20261105/cases.json'),true,512,JSON_THROW_ON_ERROR);
 foreach(['post_fix_impact'=>'postfix_fractional','growth_opportunities'=>'growth_normalized','decline_detection'=>'decline_boundary'] as $service=>$case){$data=json_decode(file_get_contents(__DIR__.'/../fixtures/series_acceptance_20261104/cases.json'),true)['cases'][$case]['input'];$fixture=['baseline'=>$data,'current'=>$data];$ids=[];
  foreach(['baseline','current'] as $side)$ids[]=Store::save($db,$t,$u,$p,$service,$fixture[$side],bin2hex(random_bytes(16)))['report_id'];
  [$a,$b]=$ids;$original=[];foreach($ids as $id)$original[$id]=Store::get($db,$t,$u,$p,$id);
  $before=(int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn();$comparison=C::get($db,$t,$u,$p,$a,$b,[]);ci($comparison['status']==='COMPARABLE',$service.' persisted comparison');ci($comparison['baseline']['id']===$a&&$comparison['current']['id']===$b,'authorized IDs');
  ci(C::get($db,$t,$u,$p,$a,$b,[])===$comparison,'read-only repeat');ci((int)$db->query('SELECT COUNT(*) FROM service_runs WHERE project_id='.$p)->fetchColumn()===$before,'no new report/job');
  foreach($ids as $id)ci(Store::get($db,$t,$u,$p,$id)===$original[$id],'immutable persisted report');
  foreach([[$a,$b],[$b,$a]] as [$left,$right]){
   denied(fn()=>C::get($db,$t,$otherUser,$p,$left,$right,[]),'LOCAL_REPORT_NOT_FOUND');
   denied(fn()=>C::get($db,$t,$u,$sameTenantProject,$left,$right,[]),'LOCAL_REPORT_NOT_FOUND');
   denied(fn()=>C::get($db,$otherTenant,$otherUser,$otherProject,$left,$right,[]),'LOCAL_REPORT_NOT_FOUND');
  }
  $foreign=Store::save($db,$t,$u,$sameTenantProject,$service,$fixture['current'],bin2hex(random_bytes(16)))['report_id'];
  denied(fn()=>C::get($db,$t,$u,$p,$a,$foreign,[]),'LOCAL_REPORT_NOT_FOUND');denied(fn()=>C::get($db,$t,$u,$p,$foreign,$b,[]),'LOCAL_REPORT_NOT_FOUND');
  $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$u]);denied(fn()=>C::get($db,$t,$u,$p,$a,$b,[]),'FORBIDDEN');$db->prepare('UPDATE project_memberships SET revoked_at=NULL WHERE project_id=? AND user_id=?')->execute([$p,$u]);
  $db->prepare('UPDATE tenant_memberships SET revoked_at=UTC_TIMESTAMP() WHERE user_id=? AND tenant_id=?')->execute([$u,$t]);denied(fn()=>C::get($db,$t,$u,$p,$a,$b,[]),'FORBIDDEN');$db->prepare('UPDATE tenant_memberships SET revoked_at=NULL WHERE user_id=? AND tenant_id=?')->execute([$u,$t]);
  $db->prepare('DELETE FROM service_runs WHERE id=?')->execute([$b]);denied(fn()=>C::get($db,$t,$u,$p,$a,$b,[]),'LOCAL_REPORT_NOT_FOUND');
 }

 echo "PASS $count MySQL scalar comparison assertions\n";
}finally{
 foreach($projects as $project){foreach(['service_alerts','service_monitor_rules','service_runs','project_urls','project_memberships'] as $table)$db->prepare('DELETE FROM '.$table.' WHERE project_id=?')->execute([$project]);$db->prepare('DELETE FROM projects WHERE id=?')->execute([$project]);}
 foreach($tenants as $tenant)$db->prepare('DELETE FROM tenant_memberships WHERE tenant_id=?')->execute([$tenant]);foreach($users as $user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);foreach($tenants as $tenant)$db->prepare('DELETE FROM tenants WHERE id=?')->execute([$tenant]);
}
