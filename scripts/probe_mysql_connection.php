<?php
declare(strict_types=1);
// Read-only, trusted CLI watchdog. No browser input or credential output.
if(PHP_SAPI!=='cli')exit(1);
if($argc!==2||!ctype_digit($argv[1])||(int)$argv[1]<1)exit(2);
require_once __DIR__.'/../src/Db.php';
try{
 $db=AIVisiory\Infrastructure\Db::connect();
 // Without PROCESS privileges MySQL exposes only this account's connections.
 $q=$db->prepare("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID=? AND DB=DATABASE() AND USER=SUBSTRING_INDEX(CURRENT_USER(),'@',1)");
 $q->execute([(int)$argv[1]]);exit((int)$q->fetchColumn()===1?0:1);
}catch(Throwable $e){exit(1);}
