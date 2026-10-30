<?php
declare(strict_types=1);
require_once __DIR__.'/../src/SensitiveActionGuard.php';
use AIVisiory\Security\SensitiveActionGuard as G;
$secret=str_repeat('z',40);
$a=G::digests(1,2,'google_link','127.0.0.1',$secret);
assert(count($a)===2);if(count($a)!==2||strlen($a[0])!==32||strlen($a[1])!==32)throw new RuntimeException('DIGEST_SIZE');
$b=G::digests(1,3,'google_link','127.0.0.1',$secret);
$c=G::digests(1,2,'google_unlink','127.0.0.1',$secret);
$d=G::digests(1,2,'google_link','127.0.0.2',$secret);
if($a[0]===$b[0]||$a[0]===$c[0]||$a[1]===$d[1]||$a[0]!==$d[0])throw new RuntimeException('DIGEST_ISOLATION');
foreach([[0,2,'google_link'],[1,2,'unknown']] as $case){try{G::digests($case[0],$case[1],$case[2],'',$secret);throw new RuntimeException('MISSING_REJECTION');}catch(RuntimeException $e){if($e->getMessage()==='MISSING_REJECTION')throw $e;}}
try{G::digests(1,2,'google_link','', 'short');throw new RuntimeException('MISSING_SECRET_REJECTION');}catch(RuntimeException $e){if($e->getMessage()==='MISSING_SECRET_REJECTION')throw $e;}
foreach(['google_link_start.php','google_unlink.php'] as $name){$s=file_get_contents(__DIR__.'/../public/'.$name);foreach(['SensitiveActionGuard::check','SensitiveActionGuard::record','Auth::verify'] as $needle)if(!str_contains($s,$needle))throw new RuntimeException('MISSING_THROTTLE: '.$name);}
echo "sensitive_action_guard_v67 OK\n";
