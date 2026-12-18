<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Dashboard/ProjectRepository.php';
use AIVisiory\Dashboard\ProjectRepository as Projects;
$f=new LargeDatasetFixture();
try{
 $connection=AIVisiory\Infrastructure\Db::connect();
 $update=$f->db->prepare('UPDATE tenant_memberships SET role=? WHERE tenant_id=? AND user_id=? AND revoked_at IS NULL');
 foreach(['owner','reader','admin','reader'] as $role){
  $update->execute([$role,$f->tenant,$f->user]);
  foreach([$connection,$f->db] as $db){
   if(Projects::membershipRole($db,$f->tenant,$f->user)!==$role)throw new RuntimeException('Stale role');
   if(!Projects::activeProject($db,$f->tenant,$f->user,$f->projects[0]))throw new RuntimeException('Lost membership');
   try{
    Projects::listArchivedForManager($db,$f->tenant,$f->user);
    if($role==='reader')throw new LogicException('Stale manager access');
   }catch(RuntimeException $e){
    if($role!=='reader'||$e->getMessage()!=='FORBIDDEN')throw $e;
   }
   Projects::listArchivedForManager($db,$f->tenant,$f->other);
  }
 }
 echo "PASS role refresh on two MySQL connections, four transitions, independent manager\n";
}finally{$f->cleanup();}
