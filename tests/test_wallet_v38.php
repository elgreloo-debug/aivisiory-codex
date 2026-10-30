<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletWorkflow.php';
use AIVisiory\Finance\WalletWorkflow as W;
$n=0;
function check(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('TEST_FAILED '.($n+1));$n++;}
function fails(callable $fn):bool{try{$fn();return false;}catch(\DomainException|\InvalidArgumentException $e){return true;}}
check(W::transition('QUOTED','CONFIRMED')==='CONFIRMED');
check(W::transition('CONFIRMED','RESERVED')==='RESERVED');
check(W::transition('RESERVED','RUNNING')==='RUNNING');
check(W::transition('RUNNING','SETTLED')==='SETTLED');
check(W::transition('SETTLED','CHARGED')==='CHARGED');
check(W::transition('CHARGED','CLOSED')==='CLOSED');
check(fails(fn()=>W::transition('QUOTED','CHARGED')));
check(fails(fn()=>W::transition('CLOSED','RESERVED')));
check(W::reserve(1000,700)===['available_cents'=>300,'reserved_cents'=>700]);
check(fails(fn()=>W::reserve(100,101)));
check(fails(fn()=>W::reserve(100,0)));
check(W::settle(700,500)===['charged_cents'=>500,'released_cents'=>200]);
check(W::settle(700,0)['released_cents']===700);
check(fails(fn()=>W::settle(700,701)));
check(fails(fn()=>W::settle(0,0)));
W::assertCurrency('USD');check(true);
check(fails(fn()=>W::assertCurrency('EUR')));
echo "wallet_v38: $n/$n PASS\n";
