<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/OfflineWorkerLimits.php';require_once __DIR__.'/ProcessDeadline.php';
/** Trusted CLI protocol; report before computation. Not an HTTP-supplied connection ID. */
final class ChildConnectionGuard {
 public static function announce(\PDO $db):void {echo 'AIVISIORY_CHILD_DB '.$db->query('SELECT CONNECTION_ID()')->fetchColumn()."\n";flush();}
 public static function watch():callable {
  $started=hrtime(true);$connection=null;
  return static function(string $stdout)use($started,&$connection):bool {
   if($connection===null){
    if(preg_match('/^AIVISIORY_CHILD_DB ([1-9][0-9]{0,19})\n/D',$stdout,$m))$connection=$m[1];
    elseif((hrtime(true)-$started)/1e9>=3)return false;
    else return true;
   }
   $probe=OfflineWorkerLimits::command(__DIR__.'/../../scripts/probe_mysql_connection.php',[$connection]);
   $r=ProcessDeadline::run($probe,2);return $r['stop_confirmed']&&!$r['timed_out']&&$r['exit_code']===0;
  };
 }
 public static function output(string $stdout):string {return preg_replace('/^AIVISIORY_CHILD_DB [1-9][0-9]{0,19}\n/D','',$stdout,1)??'';}
}
