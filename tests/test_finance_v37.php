<?php
declare(strict_types=1);
require __DIR__.'/../src/Finance/OperationPricing.php';
use AIVisiory\Finance\OperationPricing;
function ok(bool $yes, string $label): void {if (!$yes) throw new RuntimeException($label); echo "PASS $label\n";}
$c=[['provider'=>'ai','cost_cents'=>30,'status'=>'VERIFIED'],['provider'=>'dataforseo','cost_cents'=>10,'status'=>'VERIFIED']];
$q=OperationPricing::quote('content',$c);
ok($q['estimated_cost_cents']===40,'cost sum');
ok($q['client_price_cents']===134,'70 percent target rounds up');
ok($q['estimated_profit_cents']===94,'profit calculated');
ok($q['margin_bps']>=7000,'target margin reached');
$q2=OperationPricing::quote('content',$c,7000,500,3);
ok($q2['client_price_cents']===174,'rounded fees included in minimum margin-safe quote');
ok($q2['margin_bps']>=7000,'rounded fee quote preserves target margin');
ok($q2['estimated_profit_cents']>0,'fees reflected in profit');
ok(OperationPricing::quota(null,'not available',null)['state']==='UNKNOWN','unknown quota not zero');
ok(OperationPricing::quota(0,'provider-api','2026-10-20T00:00:00Z')['state']==='KNOWN','zero quota explicit');
foreach ([[],[['provider'=>'x','cost_cents'=>1,'status'=>'STALE']],[['provider'=>'x','cost_cents'=>1,'status'=>'DEMO']]] as $bad) {try {OperationPricing::quote('content',$bad); throw new RuntimeException('accepted bad cost');} catch (InvalidArgumentException|DomainException $e) {ok(true,'reject missing or unverified costs');}}
try {OperationPricing::quote('content',$c,7000,3000); throw new RuntimeException('accepted zero denominator');} catch (InvalidArgumentException $e) {ok(true,'reject impossible margin');}
