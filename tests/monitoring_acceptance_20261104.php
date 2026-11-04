<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/View.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$f=json_decode(file_get_contents(__DIR__.'/fixtures/monitoring_acceptance_20261104/cases.json'),true,512,JSON_THROW_ON_ERROR);$n=0;$ledger=[];
function seriesCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
foreach($f['cases'] as $name=>$case){
 if(isset($case['error'])){try{Executor::run($case['service'],$case['input'],8);throw new LogicException('INVALID_ACCEPTED '.$name);}catch(InvalidArgumentException $e){seriesCheck($e->getMessage()===$case['error'],$name.' expected '.$case['error'].' got '.$e->getMessage());}$ledger[$name]='PASS';continue;}
 foreach(['en','ru','uk'] as $lang){$r=Executor::run($case['service'],$case['input'],8,$lang);foreach($case['expected'] as $path=>$expected){$v=$r;foreach(str_starts_with($path,'/')?array_map(static fn($p)=>str_replace(['~1','~0'],['/','~'],$p),explode('/',substr($path,1))):explode('.',$path) as $key){seriesCheck(is_array($v)&&array_key_exists($key,$v),$name.' path '.$path);$v=$v[$key];}seriesCheck(is_numeric($v)&&is_numeric($expected)?(float)$v===(float)$expected:$v===$expected,$name.' '.$path);}
 seriesCheck($r['input_provenance']['independently_verified']===false,$name.' not verified');$saved=['id'=>620,'created_at'=>'2026-11-04 12:00:00','result'=>$r];seriesCheck(str_contains(View::render($saved,$lang),$case['service']),$name.' HTML');if($case['pdf']??false)file_put_contents(__DIR__.'/../verification/monitoring-acceptance-2026-11-04/pdf/'.$name.'-'.$lang.'.pdf',Pdf::render($saved,$lang));}
 $again=Executor::run($case['service'],$case['input'],8);seriesCheck($again['metrics']===$r['metrics'],$name.' repeat');$ledger[$name]='PASS';
}
file_put_contents(__DIR__.'/../verification/monitoring-acceptance-2026-11-04/targeted.json',json_encode(['status'=>'PASS','assertions'=>$n,'cases'=>$ledger,'full_acceptance'=>false],JSON_PRETTY_PRINT));echo "PASS $n monitoring assertions\n";
