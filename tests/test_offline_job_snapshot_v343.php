<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineJobLifecycle.php';
use AIVisiory\Services\OfflineJobLifecycle as L;
function reject(callable $fn,string $class):void {try{$fn();}catch(Throwable $e){if($e instanceof $class)return;throw $e;}throw new RuntimeException('Expected '.$class);}
$r=L::create('job_123','seo_audit');
$r=L::advanceIfRevision($r,0,'VALIDATED');
reject(fn()=>L::advanceIfRevision($r,0,'RUNNING'),DomainException::class);
$r=L::advanceIfRevision($r,1,'RUNNING');
$r=L::advanceIfRevision($r,2,'SUCCEEDED');
$json=L::encodeSnapshot($r);
if(L::decodeSnapshot($json)!==$r)throw new RuntimeException('roundtrip');
reject(fn()=>L::decodeSnapshot('{broken'),InvalidArgumentException::class);
reject(fn()=>L::decodeSnapshot(str_replace('"SUCCEEDED"','"CREATED"',$json)),InvalidArgumentException::class);
$large=$r;$large['result']=['data'=>str_repeat('x',500)];reject(fn()=>L::encodeSnapshot($large,256),LengthException::class);
reject(fn()=>L::decodeSnapshot(str_repeat('a',1024),256),LengthException::class);
reject(fn()=>L::advanceIfRevision($r,3,'RUNNING'),DomainException::class);
echo "PASS offline job snapshot v343\n";
