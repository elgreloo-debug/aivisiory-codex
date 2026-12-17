<?php
declare(strict_types=1);
// Read-only, trusted CLI watchdog. No browser input or credential output.
if(PHP_SAPI!=='cli')exit(1);
$job=null;
if(($argv[1]??null)==='--watch-job'){
 $job=$argv[2]??'';
 if(!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$job))exit(2);
 array_splice($argv,1,2);
}
$scope=null;$ids=array_slice($argv,1);$flag=array_search('--scope',$ids,true);
if($flag!==false){
 if(count($ids)!==$flag+3)exit(2);
 $scope=array_slice($ids,$flag+1);$ids=array_slice($ids,0,$flag);
 foreach($scope as $value)if(!ctype_digit($value)||(int)$value<1)exit(2);
}
if(count($ids)<1||count($ids)>2)exit(2);
foreach($ids as $id)if(!ctype_digit($id)||(int)$id<1)exit(2);
require_once __DIR__.'/../src/Db.php';
try{
 $db=AIVisiory\Infrastructure\Db::connect();
 // Without PROCESS privileges MySQL exposes only this account's connections.
 $q=$db->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID=? AND DB=DATABASE() AND USER=SUBSTRING_INDEX(CURRENT_USER(),'@',1)");
 foreach($ids as $id){$q->execute([(int)$id]);if((int)$q->fetchColumn()!==1)exit(1);}
 if($scope!==null){
  require_once __DIR__.'/../src/Security.php';
  $q=$db->prepare('SELECT tenant_id FROM projects WHERE id=?');$q->execute([(int)$scope[1]]);$tenant=$q->fetchColumn();
  if($tenant===false||!AIVisiory\Security\Security::projectAccess($db,(int)$tenant,(int)$scope[0],(int)$scope[1]))exit(3);
  if($job!==null){
   require_once __DIR__.'/../src/Services/MySqlOfflineJobRepository.php';
   $record=AIVisiory\Services\MySqlOfflineJobRepository::read($db,(int)$scope[0],(int)$scope[1],$job);
   if(!$record)exit(1);
   if(($record['stop_state']??null)==='REQUESTED')exit(4);
  }
 }
 exit(0);
}catch(Throwable $e){exit(1);}
