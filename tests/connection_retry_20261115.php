<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ConnectionRetry.php';
use AIVisiory\Infrastructure\ConnectionRetry as R;
final class RetryTestPDO extends PDO { public function __construct(){} }
$n=0;
function crCheck(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('RETRY_CONTRACT_FAILED');$n++;}
foreach([2002,2003,2006,2013] as $code){
 $calls=0;$delays=[];$db=new RetryTestPDO();
 $result=R::connect(static function()use(&$calls,$code,$db){$calls++;if($calls<3){$e=new PDOException('private detail');$e->errorInfo=['HY000',$code,'secret'];throw $e;}return $db;},static function($d)use(&$delays){$delays[]=$d;});
 crCheck($result===$db&&$calls===3&&$delays===[250000,500000]);
}
foreach([1045,1049,1142,1213,0] as $code){
 $calls=0;$e=new PDOException('private');$e->errorInfo=['HY000',$code,'private'];
 try{R::connect(static function()use(&$calls,$e){$calls++;throw $e;},static function(){throw new RuntimeException('UNEXPECTED_RETRY');});throw new RuntimeException('MISSING_ERROR');}catch(PDOException $caught){crCheck($calls===1&&$caught===$e);}
}
$calls=0;$e=new PDOException('offline');$e->errorInfo=['HY000',2002,'private'];
try{R::connect(static function()use(&$calls,$e){$calls++;throw $e;},static fn($d)=>null);throw new RuntimeException('MISSING_ERROR');}catch(PDOException $caught){crCheck($calls===3&&$caught===$e);}
try{R::connect(static function(){throw new RuntimeException('MYSQL_SERVER_VERSION_UNSUPPORTED');});throw new LogicException('MISSING_ERROR');}catch(RuntimeException $e){crCheck($e->getMessage()==='MYSQL_SERVER_VERSION_UNSUPPORTED');}
echo "PASS $n connection retry checks\n";
