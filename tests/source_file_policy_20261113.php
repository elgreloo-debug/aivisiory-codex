<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/PilotLimits.php';require_once __DIR__.'/../src/ServiceWorkbench/BatchImportText.php';require_once __DIR__.'/../src/ServiceWorkbench/LargeDatasetText.php';
use AIVisiory\ServiceWorkbench\{PilotLimits as P,BatchImportText as B,LargeDatasetText as L};
$before=getenv('AIVISIORY_PILOT_LIMITS');$n=0;function sfp(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('SOURCE_FILE_POLICY_FAILED');$n++;}
try{foreach(['NO','YES'] as $flag){putenv('AIVISIORY_PILOT_LIMITS='.$flag);foreach([64,256] as $m)sfp(P::sourceFileBytes($m*1048576)===($flag==='YES'?16:$m)*1048576);foreach(['en','ru','uk','ua'] as $lang){$hint=B::limitHint($flag==='YES'?10000:50000,$lang,P::sourceFileBytes(64*1048576));sfp(str_contains($hint,($flag==='YES'?'16':'64').' MiB'));$text=L::upload($lang);sfp(!empty($text['source_size']));if($flag==='YES')sfp(str_contains($text['upload_help'],'16 MiB')&&!str_contains($text['upload_help'],'256 MiB')&&!str_contains($text['upload_help'],'64 MiB'));}}
 putenv('AIVISIORY_PILOT_LIMITS=YES');sfp(P::sourceFileBytes(1024)===1024);
 try{P::sourceFileBytes(0);throw new LogicException('invalid ceiling');}catch(InvalidArgumentException $e){sfp($e->getMessage()==='INVALID_SOURCE_FILE_LIMIT');}
 putenv('AIVISIORY_PILOT_LIMITS=INVALID');try{P::sourceFileBytes(67108864);throw new LogicException('invalid flag');}catch(RuntimeException $e){sfp($e->getMessage()==='PILOT_LIMITS_CONFIGURATION');}
}finally{$before===false?putenv('AIVISIORY_PILOT_LIMITS'):putenv('AIVISIORY_PILOT_LIMITS='.$before);}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Opt-in client source-file policy, localized hints, defaults and fail-closed flag; no server original-byte assertion']).PHP_EOL;
