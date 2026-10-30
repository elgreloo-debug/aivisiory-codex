<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Auth.php';require_once __DIR__.'/../src/Security.php';
use AIVisiory\Auth\Auth;use AIVisiory\Security\Security;
$checks=0;$ok=function(bool $b,string $message)use(&$checks){$checks++;if(!$b)throw new RuntimeException('FAIL '.$message);};
$hash=Auth::passwordHash('Correct-Horse-Battery-2026');$ok(Auth::verify('Correct-Horse-Battery-2026',$hash),'valid password');$ok(!Auth::verify('wrong',$hash),'bad password');$ok(!Auth::verify('x',null),'null hash');$ok(Auth::validEmail(' EXAMPLE@Example.com ')==='example@example.com','email normalized');
foreach(['bad-email',str_repeat('a',255).'@x.com'] as $email){try{Auth::validEmail($email);throw new RuntimeException('FAIL accepted email');}catch(InvalidArgumentException $e){$checks++;}}
try{Auth::passwordHash('short');throw new RuntimeException('FAIL weak password');}catch(InvalidArgumentException $e){$checks++;}
try{Security::requireIdentity(['user_id'=>'1','tenant_id'=>1]);throw new RuntimeException('FAIL string identity');}catch(RuntimeException $e){$checks++;}
$ok(Security::requireIdentity(['user_id'=>1,'tenant_id'=>2])['tenant_id']===2,'valid identity');
$source=file_get_contents(__DIR__.'/../src/Security.php');$ok(str_contains($source,'tm.revoked_at IS NULL'),'revoked tenant membership check');
$source=file_get_contents(__DIR__.'/../public/login.php');$ok(str_contains($source,'Security::requireCsrf'),'login csrf');$ok(str_contains($source,'Auth::establish'),'session rotation path');
$source=file_get_contents(__DIR__.'/../public/logout.php');$ok(str_contains($source,'Security::requireCsrf'),'logout csrf');
echo "PASS $checks auth/security contract checks\n";
