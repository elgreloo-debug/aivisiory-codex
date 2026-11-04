<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\{Executor,ReportComparison};
$n=0;function identityCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$cases=json_decode(file_get_contents(__DIR__.'/fixtures/attribution_mentions_20261104/cases.json'),true,512,JSON_THROW_ON_ERROR)['cases'];$input=$cases['ai_literal']['input'];$a=Executor::run('ai_mentions',$input,8);$input['entity']='Other';$b=Executor::run('ai_mentions',$input,8);$comparison=ReportComparison::compare($a,$b);
identityCheck($comparison['status']==='INCOMPARABLE'&&$comparison['changes']===[],'different target cannot be compared');foreach($comparison['not_measured'] as $row)identityCheck($row['reason']==='SAMPLE_SCOPE_MISMATCH','target mismatch disclosed');
$input['entity']=' acme ';$same=Executor::run('ai_mentions',$input,8);identityCheck(ReportComparison::compare($a,$same)['status']==='COMPARABLE','case and surrounding whitespace same literal target');
$input['entity']='Acme brand';$input['responses'][0]['answer']='Acme brand';$one=Executor::run('ai_mentions',$input,8);$input['entity']='Acme  brand';$two=Executor::run('ai_mentions',$input,8);identityCheck($one['metrics']['entity_matches']===1&&$two['metrics']['entity_matches']===0,'literal internal spaces preserved');identityCheck(ReportComparison::compare($one,$two)['status']==='INCOMPARABLE','different literal spacing has distinct scope');
file_put_contents(__DIR__.'/../verification/report-detail-acceptance-2026-11-04/identity-comparison.json',json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Literal target identity and comparison safety,not entity resolution'],JSON_PRETTY_PRINT));echo "PASS $n AI identity comparison assertions\n";
