<?php
declare(strict_types=1);
// Read-only, trusted CLI watchdog. No browser input or credential output.
if(PHP_SAPI!=='cli')exit(1);
if($argc<2||$argc>3)exit(2);
foreach(array_slice($argv,1) as $id)if(!ctype_digit($id)||(int)$id<1)exit(2);
require_once __DIR__.'/../src/Db.php';
try{
 $db=AIVisiory\Infrastructure\Db::connect();
 // Without PROCESS privileges MySQL exposes only this account's connections.
 $q=$db->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID=? AND DB=DATABASE() AND USER=SUBSTRING_INDEX(CURRENT_USER(),'@',1)");
 foreach(array_slice($argv,1) as $id){$q->execute([(int)$id]);if((int)$q->fetchColumn()!==1)exit(1);}exit(0);
}catch(Throwable $e){exit(1);}
