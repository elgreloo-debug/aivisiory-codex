<?php
declare(strict_types=1);
$old=[];foreach(['AIVISIORY_GROQ_TEST_MODE','AIVISIORY_GROQ_PRODUCTION_DISPATCH','AIVISIORY_GROQ_CUSTOMER_BILLING','AIVISIORY_RATE_SECRET'] as $k){$old[$k]=getenv($k);putenv($k);}$n=0;
function workerCheck(bool $ok):void{global $n;$n++;if(!$ok)throw new RuntimeException('Worker CLI guard failed');}
function workerCommand(array $args):array{$pipes=[];$p=proc_open(array_merge([PHP_BINARY,__DIR__.'/../scripts/groq_worker.php'],$args),[1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($p))throw new RuntimeException('TEST_PROCESS_UNAVAILABLE');$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return [proc_close($p),$out,$err];}
try{[$code,$out]=workerCommand(['--once']);workerCheck($code===0&&json_decode($out,true)['state']==='DISABLED');foreach([['--once','--loop'],['--once','--once'],['--recover','--once'],['--loop','--fixture-response=/not/read'],['--unknown']] as $args){[$code,,$error]=workerCommand($args);workerCheck($code===2&&trim($error)==='INVALID_WORKER_OPTIONS');}putenv('AIVISIORY_GROQ_TEST_MODE=YES');[$code,$out,$error]=workerCommand(['--once']);$event=json_decode($error,true);workerCheck($code===1&&$out===''&&$event['event']==='GROQ_WORKER_BLOCKED_OR_UNAVAILABLE'&&!str_contains($error,'GROQ_CONSENT_SECRET_REQUIRED'));}
finally{foreach($old as $k=>$v)$v===false?putenv($k):putenv($k.'='.$v);}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Disabled mode,conflicting options,sanitised structured failure;no DB mutation or provider request'])."\n";
