<?php
declare(strict_types=1);
require __DIR__.'/../src/Finance/DemoQuote.php';
use AIVisiory\Finance\DemoQuote;
$cat=DemoQuote::catalogue(__DIR__.'/../config/demo_prices_v61.json');
$q=DemoQuote::calculate(3,['page_seo','technical_seo'],$cat);
assert($q['estimated_cost_microusd']===60000);assert($q['estimated_price_cents']===20);assert($q['can_charge']===false);assert($q['status']==='DEMO_NOT_PAYABLE');
$q=DemoQuote::calculate(2,['page_seo'],$cat,['page_seo'=>['cost_microusd'=>25000,'enabled'=>1]]);
assert($q['estimated_cost_microusd']===50000);assert($q['estimated_price_cents']===17);
foreach([fn()=>DemoQuote::calculate(0,['page_seo'],$cat),fn()=>DemoQuote::calculate(1,['unknown'],$cat),fn()=>DemoQuote::calculate(1,['page_seo','page_seo'],$cat),fn()=>DemoQuote::calculate(1,['page_seo'],$cat,['page_seo'=>['cost_microusd'=>100,'enabled'=>0]])] as $f){$thrown=false;try{$f();}catch(\InvalidArgumentException|\DomainException $e){$thrown=true;}assert($thrown);}
echo "demo_quote_v61 PASS\n";
