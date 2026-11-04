<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/EncryptedSnapshot.php';require_once __DIR__.'/../src/DataLifecycle/AccountErasure.php';
use AIVisiory\Operations\EncryptedSnapshot as B;use AIVisiory\DataLifecycle\AccountErasure as A;
// Exercise source-level SensitiveParameter protection even on a debug PHP with
// argument dumps enabled. The strings below are test canaries, not credentials.
$old=ini_get('zend.exception_ignore_args');ini_set('zend.exception_ignore_args','0');$n=0;
try{
 $canary=str_repeat('TEST_KEY_CANARY_',3);
 try{B::read('/path/that/does/not/exist',$canary);throw new LogicException('invalid backup accepted');}catch(InvalidArgumentException $e){if(str_contains($e->getTraceAsString(),$canary)||str_contains($e->getTraceAsString(),'TEST_KEY_CANARY'))throw new RuntimeException('backup key leaked in trace');$n++;}
 $password='TEST_PASSWORD_CANARY_123';$fake=(new ReflectionClass(PDO::class))->newInstanceWithoutConstructor();
 try{A::close($fake,0,'none@example.invalid',$password,str_repeat('a',64),str_repeat('b',32));throw new LogicException('invalid user accepted');}catch(InvalidArgumentException $e){if(str_contains($e->getTraceAsString(),$password))throw new RuntimeException('password leaked in trace');$n++;}
}finally{ini_set('zend.exception_ignore_args',(string)$old);}
echo "PASS $n sensitive argument trace checks\n";
