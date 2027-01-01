<?php
declare(strict_types=1);
use AIVisiory\Platform\{OperationsReadModel as Ops,OperatorProjectView};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Platform/OperationsReadModel.php';
require_once __DIR__.'/../../src/Platform/OperatorProjectView.php';
function checkOps(bool $pass,string $test):void{if(!$pass)throw new RuntimeException($test);}
$f=new LargeDatasetFixture();
$db=$f->db;
try{
 $db->beginTransaction();
 $seed=bin2hex(random_bytes(6));
 $admin=$db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'unused','unused',?)");
 foreach(['owner','operator'] as $role){
  $admin->execute(["$role-$seed@example.invalid",$role]);
  $ids[$role]=(int)$db->lastInsertId();
 }
 $owner=$ids['owner'];$op=$ids['operator'];
 $project=$db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)');
 $grant=$db->prepare('INSERT INTO operator_project_access(operator_id,project_id,tenant_id) VALUES(?,?,?)');
 for($i=1;$i<=104;$i++){
  $project->execute([$f->tenant,sprintf('site-%03d.example',$i)]);
  $pid=(int)$db->lastInsertId();$f->projects[]=$pid;
  if($i<104)$grant->execute([$op,$pid,$f->tenant]);
 }
 $read=fn($args)=>Ops::live($db,'projects',['ops_projects_fragment'=>'1']+$args,$op,'en')[0];
 $first=$read(['ops_projects_sort'=>'hostname','ops_projects_dir'=>'asc']);
 $second=$read(['ops_projects_sort'=>'hostname','ops_projects_dir'=>'asc','ops_projects_page'=>'2']);
 checkOps($first['total']===103&&count($first['rows'])===100&&count($second['rows'])===3,'Separate batches');
 checkOps($first['rows'][0]['hostname']==='site-001.example'&&$second['rows'][0]['hostname']==='site-101.example','Order');
 checkOps($read(['ops_projects_q'=>'site-104'])['total']===0&&$read(['ops_projects_q'=>'%_'])['total']===0,'Literal scoped search');
 $db->prepare("INSERT INTO login_attempts(identity_digest,succeeded) VALUES(?,1),(?,0)")->execute([random_bytes(32),random_bytes(32)]);
 $attempts=Ops::live($db,'security',['ops_login_attempts_fragment'=>'1','ops_login_attempts_q'=>'невдало','ops_login_attempts_sort'=>'outcome'],null,'uk');
 checkOps(count($attempts)===1&&$attempts[0]['rows'][0]['outcome']==='failed','Localized outcome');
 foreach(['users','projects','services','costs','billing','jobs','security','audit','reports'] as $view){
  $legacy=Ops::load($db,$view);
  $fresh=Ops::live($db,$view,[],null,'en');
  foreach($fresh as $index=>$section){
   checkOps($section['rows']===$legacy[$index]['rows'],"Legacy order $view");
   foreach($section['columns'] as $column){
    $prefix='ops_'.$section['key'].'_';
    $list=Ops::live($db,$view,[$prefix.'fragment'=>'1',$prefix.'q'=>'literal_%',$prefix.'sort'=>$column],null,'ru');
    checkOps(count($list)===1&&$list[0]['key']===$section['key'],'Single section '.$column);
   }
  }
 }
 $pid=$f->projects[2];
 $db->prepare("INSERT INTO operator_project_events(actor_id,operator_id,project_id,tenant_id,action) VALUES(?,?,?,?,'GRANT')")
   ->execute([$owner,$op,$pid,$f->tenant]);
 $history=OperatorProjectView::panel($db,$pid,'ru','mock-token',['ops_changes_q'=>'Разрешить','ops_changes_fragment'=>'1']);
 checkOps(str_contains($history,'Разрешить просмотр')&&!str_contains($history,'@example')&&!str_contains($history,'mock-token'),'Events without email or token');
 $assigned=OperatorProjectView::panel($db,$pid,'uk','mock-token',['ops_assigned_fragment'=>'1']);
 checkOps(str_contains($assigned,'mock-token')&&str_contains($assigned,'value="REVOKE"')&&!str_contains($assigned,'value="GRANT"'),'Revoke only');
 $db->prepare('DELETE FROM operator_project_access WHERE operator_id=? AND project_id=?')->execute([$op,$pid]);
 checkOps($read(['ops_projects_q'=>'site-001'])['total']===0,'Immediate revocation');
 $db->prepare('UPDATE platform_administrators SET enabled=0 WHERE id=?')->execute([$op]);
 checkOps($read([])['total']===0,'Disabled operator');
 echo "PASS MySQL operations, filters, all column orders, assignments, scope and revocation\n";
}finally{
 if($db->inTransaction())$db->rollBack();
 $f->cleanup();
}
