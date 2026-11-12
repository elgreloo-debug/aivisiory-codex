<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/BatchImport.php';
require_once __DIR__.'/../src/ServiceWorkbench/BatchImportText.php';
use AIVisiory\ServiceWorkbench\{PilotLimits as P,NativeBatchImport as N,BatchImportText as T};
$old=getenv('AIVISIORY_PILOT_LIMITS');$n=0;
function pr(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
function prReject(callable $f,string $code):void{try{$f();throw new LogicException('accepted '.$code);}catch(InvalidArgumentException|RuntimeException $e){pr($e->getMessage()===$code,$code);}}
try{
 foreach([null,'','NO'] as $flag){putenv($flag===null?'AIVISIORY_PILOT_LIMITS':'AIVISIORY_PILOT_LIMITS='.$flag);pr(!P::enabled(),'default/off unchanged');P::rows(1000000);$n++;}
 putenv('AIVISIORY_PILOT_LIMITS=YES');pr(P::enabled(),'explicit opt-in');foreach([0,1,9999,10000] as $rows){P::rows($rows);$n++;}prReject(fn()=>P::rows(10001),'PILOT_ROW_LIMIT');prReject(fn()=>P::rows(-1),'INVALID_ROWS');
 foreach(['yes','true','1',' NO '] as $flag){putenv('AIVISIORY_PILOT_LIMITS='.$flag);prReject(fn()=>P::enabled(),'PILOT_LIMITS_CONFIGURATION');}
 putenv('AIVISIORY_PILOT_LIMITS=YES');$cases=json_decode(file_get_contents(__DIR__.'/fixtures/p1_input_modes_20261106/extra.json'),true,64,JSON_THROW_ON_ERROR)['cases'];
 foreach(['gsc','ga4'] as $service){$h=$cases[$service.'/native_envelope']['input'];$h['response']['rows']=[];$h['response']['rowCount']=10000;pr(N::describe($service,$h,10000)['_native']['expected_rows']===10000,'native boundary '.$service);prReject(fn()=>N::describe($service,$h,10001),'PILOT_ROW_LIMIT');putenv('AIVISIORY_PILOT_LIMITS=NO');$h['response']['rowCount']=10001;pr(N::describe($service,$h,10001)['_native']['expected_rows']===10001,'off native larger input unchanged '.$service);putenv('AIVISIORY_PILOT_LIMITS=YES');}
 foreach(['en','ru','uk','ua'] as $lang){$m=T::message('PILOT_ROW_LIMIT',$lang);pr($m!==''&&!str_contains($m,'PILOT_ROW_LIMIT'),'localized limit '.$lang);}
}finally{putenv($old===false?'AIVISIORY_PILOT_LIMITS':'AIVISIORY_PILOT_LIMITS='.$old);}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Opt-in row ceiling, strict flag, GSC/GA4 native boundaries, localized errors']).PHP_EOL;
