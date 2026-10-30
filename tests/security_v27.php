<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Security.php';require_once __DIR__.'/../src/SessionGuard.php';require_once __DIR__.'/../src/LoginGuard.php';require_once __DIR__.'/../src/Auth.php';
use AIVisiory\Security\SessionGuard;use AIVisiory\Security\LoginGuard;
function expectReject(callable $fn):void {try{$fn();}catch(RuntimeException $e){return;}throw new Exception('Expected rejection');}
$now=100000;$ok=['user_id'=>1,'tenant_id'=>2,'authenticated_at'=>$now-300,'last_seen_at'=>$now-20];
assert(SessionGuard::validate($ok,$now)['tenant_id']===2);
expectReject(fn()=>SessionGuard::validate(array_merge($ok,['last_seen_at'=>$now-1801]),$now));
expectReject(fn()=>SessionGuard::validate(array_merge($ok,['authenticated_at'=>$now-28801,'last_seen_at'=>$now-20]),$now));
expectReject(fn()=>SessionGuard::validate(array_merge($ok,['last_seen_at'=>$now+1]),$now));
expectReject(fn()=>SessionGuard::validate(array_merge($ok,['last_seen_at'=>$now-400]),$now));
expectReject(fn()=>SessionGuard::validate(['user_id'=>1,'tenant_id'=>2],$now));
expectReject(fn()=>LoginGuard::digest('x@y.com',1,'127.0.0.1','short'));
$a=LoginGuard::digest('X@Y.COM',1,'127.0.0.1',str_repeat('a',32));
$b=LoginGuard::digest('x@y.com',1,'127.0.0.1',str_repeat('a',32));
$c=LoginGuard::digest('x@y.com',1,'127.0.0.2',str_repeat('a',32));
assert(hash_equals($a,$b)&&!hash_equals($a,$c));
echo "PASS: 9 security checks (no database)\n";
