<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletWorkflow.php';
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
require_once __DIR__.'/../src/Locale/Translator.php';
use AIVisiory\Finance\WalletWorkflow as W;
use AIVisiory\Finance\WalletIntegrityAudit as A;
use AIVisiory\Locale\Translator as T;
$checks=0;
function check435(bool $ok,string $name):void{global $checks;$checks++;if(!$ok)throw new RuntimeException('FAIL '.$name);}
function rejects435(callable $fn,string $name):void{try{$fn();}catch(DomainException|InvalidArgumentException $e){check435(true,$name);return;}check435(false,$name);}
foreach(['en','ru','uk'] as $locale){$dict=require __DIR__.'/../src/Locale/'.$locale.'.php';$en=require __DIR__.'/../src/Locale/en.php';check435(array_keys($dict)===array_keys($en),'locale keys '.$locale);foreach($dict as $key=>$value){check435(is_string($value)&&trim($value)!=='','nonempty '.$locale.' '.$key);check435(T::text($locale,$key)===$value,'translator '.$locale.' '.$key);}}
check435(T::fromPath('/ua/pricing')==='uk','UA path');check435(T::fromPath('/ru/pricing')==='ru','RU path');
foreach([[-1,10],[10,0],[0,1]] as [$balance,$quote])rejects435(fn()=>W::reserve($balance,$quote),'reserve invalid');
rejects435(fn()=>W::reserve(10,11),'reserve insufficient');
check435(W::reserve(100,35)===['available_cents'=>65,'reserved_cents'=>35],'reserve exact');
foreach([[0,0],[10,-1],[10,11]] as [$reserved,$charge])rejects435(fn()=>W::settle($reserved,$charge),'settle invalid');
check435(W::settle(100,40)===['charged_cents'=>40,'released_cents'=>60],'settle exact');
foreach([['QUOTED','CHARGED'],['CLOSED','RUNNING'],['RUNNING','CHARGED']] as [$from,$to])rejects435(fn()=>W::transition($from,$to),'invalid state');
rejects435(fn()=>W::assertCurrency('EUR'),'currency guard');
$op=['id'=>7,'state'=>'RESERVED','quote_cents'=>100,'reserved_cents'=>100,'charged_cents'=>0];
$event=['operation_id'=>7,'event_key'=>'reserve:7','event_type'=>'RESERVE','available_delta_cents'=>-100,'reserved_delta_cents'=>100];
check435(A::verifyOperation($op,[$event])['ok'],'valid reservation');
foreach(['event_key'=>'', 'event_type'=>'CREDIT', 'available_delta_cents'=>'1.0', 'reserved_delta_cents'=>PHP_INT_MAX, 'operation_id'=>8] as $field=>$value){$e=$event;$e[$field]=$value;check435(!A::verifyOperation($op,[$e])['ok'],'ledger mutation '.$field);}
$bad=$op;$bad['quote_cents']='100.5';check435(!A::verifyOperation($bad,[$event])['ok'],'reject fractional quote');
$bad=$op;$bad['reserved_cents']=PHP_INT_MAX;check435(!A::verifyOperation($bad,[$event])['ok'],'reject inconsistent reserve');
echo "PASS autonomous hardening v435: $checks assertions\n";
