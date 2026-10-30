<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineJobLifecycle.php';
use AIVisiory\Services\OfflineJobLifecycle as L;
function rejects(array $r):void {try{L::validate($r);}catch(InvalidArgumentException $e){return;}throw new RuntimeException('tampered history accepted');}
$r=L::create('job_1','seo_audit');L::validate($r);
$r=L::advance($r,'VALIDATED');$r=L::advance($r,'RUNNING');$r=L::advance($r,'SUCCEEDED');L::validate($r);
$t=$r;$t['revision']=2;rejects($t);
$t=$r;$t['events'][2]['status']='SUCCEEDED';rejects($t);
$t=$r;$t['events'][1]['revision']=10;rejects($t);
$t=$r;$t['events'][3]['error']='INVALID';rejects($t);
$t=$r;$t['billable']=true;rejects($t);
try{L::advance($r,'RUNNING');throw new RuntimeException('terminal transition accepted');}catch(DomainException $e){}
echo "PASS offline job history integrity v342\n";
