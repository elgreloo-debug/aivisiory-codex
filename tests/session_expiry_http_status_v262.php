<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
$now=100000;
$valid=['user_id'=>1,'tenant_id'=>2,'authenticated_at'=>$now-100,'last_seen_at'=>$now-10];
$cases=[
 ['name'=>'idle expiration','session'=>array_replace($valid,['last_seen_at'=>$now-1801]),'code'=>401],
 ['name'=>'absolute expiration','session'=>array_replace($valid,['authenticated_at'=>$now-28801]),'code'=>401],
 ['name'=>'future last seen','session'=>array_replace($valid,['last_seen_at'=>$now+1]),'code'=>401],
 ['name'=>'missing timestamps','session'=>['user_id'=>1,'tenant_id'=>2],'code'=>401],
 ['name'=>'missing identity','session'=>['authenticated_at'=>$now-10,'last_seen_at'=>$now-10],'code'=>401],
];
$count=0;
foreach($cases as $case){
 try{SessionGuard::validate($case['session'],$now);throw new LogicException('Accepted invalid '.$case['name']);}
 catch(RuntimeException $e){$actual=Security::errorCode($e);if($actual!==$case['code'])throw new LogicException($case['name'].': expected '.$case['code'].' got '.$actual);$count++;}
}
foreach([['FORBIDDEN',403],['CSRF_INVALID',403],['UNAUTHENTICATED',401],['UNEXPECTED_FAILURE',500]] as [$message,$expected]){
 $actual=Security::errorCode(new RuntimeException($message));
 if($actual!==$expected)throw new LogicException('Unexpected mapping '.$message);$count++;
}
if(SessionGuard::validate($valid,$now)['user_id']!==1)throw new LogicException('Valid session rejected');$count++;
echo "PASS: $count session/status assertions\n";
