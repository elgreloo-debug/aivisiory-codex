<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ImpactEndpoint.php';
use AIVisiory\Http\ImpactEndpoint;
use AIVisiory\Security\SafeUrlPolicy;
require_once __DIR__.'/../src/SafeUrlPolicy.php';
$pass=0;$fail=0;
function check(bool $ok,string $name):void{global $pass,$fail; if($ok){$pass++;echo "PASS $name\n";}else{$fail++;echo "FAIL $name\n";}}
check(class_exists(ImpactEndpoint::class),'endpoint loads');
check(class_exists(SafeUrlPolicy::class),'URL policy loads');
foreach(['http://127.0.0.1','http://localhost','file:///etc/passwd','http://user:pass@example.com'] as $u){try{SafeUrlPolicy::parse($u);check(false,'URL rejected '.$u);}catch(InvalidArgumentException){check(true,'URL rejected '.$u);}}
check(SafeUrlPolicy::parse('https://example.com/article')['host']==='example.com','public domain allowed');
try{AIVisiory\Security\Security::requireIdentity([]);check(false,'auth fail closed');}catch(RuntimeException $e){check($e->getMessage()==='UNAUTHENTICATED','auth fail closed');}
$schema=file_get_contents(__DIR__.'/../sql/001_foundation.sql');foreach(['tenants','users','projects','project_memberships','project_urls','impact_daily_metrics'] as $table)check(str_contains($schema,'CREATE TABLE IF NOT EXISTS '.$table),'migration table '.$table);
exit($fail?1:0);
