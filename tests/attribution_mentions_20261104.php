<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/View.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,MetricText};
$f=json_decode(file_get_contents(__DIR__.'/fixtures/attribution_mentions_20261104/cases.json'),true,512,JSON_THROW_ON_ERROR);$relative=getenv('AIVISIORY_ATTRIBUTION_OUT')?:'verification/attribution-mentions-2026-11-04';
if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$relative)||str_contains($relative,'..'))throw new RuntimeException('INVALID_OUTPUT');
$out=dirname(__DIR__).'/'.$relative;
if(getenv('AIVISIORY_ATTRIBUTION_OUT')){for($dir=$out;$dir!==dirname(__DIR__);$dir=dirname($dir))if(is_link($dir)||is_file($dir.'/receipt.json'))throw new RuntimeException('REFUSE_SEALED_OR_SYMLINK_OUTPUT');}
if(!is_dir($out.'/pdf'))mkdir($out.'/pdf',0775,true);
$n=0;$ledger=[];
function amCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
foreach($f['cases'] as $name=>$case){
 if(isset($case['error'])){try{Executor::run($case['service'],$case['input'],8);throw new LogicException('INVALID_ACCEPTED '.$name);}catch(InvalidArgumentException $e){amCheck($e->getMessage()===$case['error'],$name.' expected '.$case['error'].' got '.$e->getMessage());}$ledger[$name]='PASS';continue;}
 foreach(['en','ru','uk'] as $lang){$r=Executor::run($case['service'],$case['input'],8,$lang);foreach($case['expected_metrics'] as $key=>$value)amCheck((float)$r['metrics'][$key]===(float)$value,$name.' '.$key);amCheck($r['input_provenance']['independently_verified']===false,$name.' unverified');$saved=['id'=>619,'created_at'=>'2026-11-04 12:00:00','result'=>$r];$html=View::render($saved,$lang);
 if(isset($case['expected_allocations'])){$alloc=array_column($r['detail']['allocations'],'revenue_cents','channel');amCheck($alloc===$case['expected_allocations'],$name.' exact allocation');amCheck(array_sum($alloc)===$case['expected_metrics']['revenue_cents'],$name.' conservation');amCheck(str_contains($html,'scope="col"')&&str_contains($html,MetricText::labels($lang)['allocation_breakdown']),$name.' accessible allocation table');foreach($r['detail']['allocations'] as $a)amCheck(str_contains($html,htmlspecialchars($a['url'],ENT_QUOTES,'UTF-8')),$name.' URL visible');}
 if($case['pdf']??false)file_put_contents($out.'/pdf/'.$name.'-'.$lang.'.pdf',Pdf::render($saved,$lang));}
 $again=Executor::run($case['service'],$case['input'],8);amCheck($again['metrics']===$r['metrics'],$name.' repeat');$ledger[$name]='PASS';
}
foreach(['revenue_attribution'=>['start'=>'2026-10-01','end'=>'2026-10-31','currency'=>'USD','orders'=>[]],'ai_mentions'=>['entity'=>'Acme','responses'=>[]]] as $service=>$input){$r=Executor::run($service,$input,8);amCheck($r['status']==='NEEDS_DATA',$service.' empty');foreach($r['metrics'] as $v)amCheck($v===null,$service.' no invented zero');}
$base=$f['cases']['linear']['input'];$base['orders'][0]['touchpoints']=array_reverse($base['orders'][0]['touchpoints']);$r=Executor::run('revenue_attribution',$base,8);amCheck(array_column($r['detail']['allocations'],'revenue_cents','channel')===['a'=>34,'b'=>34,'c'=>33],'tie order stable');
file_put_contents($out.'/targeted.json',json_encode(['status'=>'PASS','assertions'=>$n,'cases'=>$ledger,'full_acceptance'=>false],JSON_PRETTY_PRINT));echo "PASS $n attribution/mention assertions\n";
