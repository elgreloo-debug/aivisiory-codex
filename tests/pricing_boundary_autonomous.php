<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/OperationPricing.php';
require_once __DIR__.'/../src/Finance/WalletWorkflow.php';
use AIVisiory\Finance\OperationPricing as P;
use AIVisiory\Finance\WalletWorkflow as W;
$pass=0;
function ok(bool $value): void {global $pass; if (!$value) throw new RuntimeException('ASSERTION_FAILED'); $pass++;}
function rejects(callable $fn, string $type): void {global $pass; try {$fn();} catch(Throwable $e) {if ($e instanceof $type) {$pass++;return;} throw $e;} throw new RuntimeException('EXPECTED_EXCEPTION: '.$type);}
$c=fn(int $n)=>[['provider'=>'fixture','cost_cents'=>$n,'status'=>'VERIFIED']];
$q=P::quote('page_seo',$c(100));ok($q['currency']==='USD');ok($q['client_price_cents']===334);ok($q['estimated_profit_cents']===234);
rejects(fn()=>P::quote('page_seo',$c(PHP_INT_MAX)),OverflowException::class);
rejects(fn()=>P::quote('page_seo',$c(PHP_INT_MAX-1),7000,0,2),OverflowException::class);
rejects(fn()=>P::quote('page_seo',$c(100),7000,3000),InvalidArgumentException::class);
rejects(fn()=>P::quote('page_seo',[['provider'=>'fixture','cost_cents'=>1,'status'=>'DEMO']]),DomainException::class);
rejects(fn()=>P::quote('page_seo',array_merge($c(PHP_INT_MAX),$c(1))),OverflowException::class);
rejects(fn()=>W::reserve(100,101),DomainException::class);
rejects(fn()=>W::reserve(-1,1),InvalidArgumentException::class);
rejects(fn()=>W::settle(100,101),DomainException::class);
ok(W::settle(100,0)['released_cents']===100);
rejects(fn()=>W::transition('CHARGED','RUNNING'),DomainException::class);
ok(W::transition('QUOTED','CONFIRMED')==='CONFIRMED');
echo "PASS $pass autonomous finance boundary assertions\n";
