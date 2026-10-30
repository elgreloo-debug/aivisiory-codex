<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/OperatorWalletQuery.php';
use AIVisiory\Finance\OperatorWalletQuery as Q;
assert(Q::filters([])===['q'=>'','audit_q'=>'','state'=>'actionable','page'=>1,'audit_page'=>1]);
assert(Q::filters(['q'=>str_repeat('я',200)])['q']===str_repeat('я',200));
foreach([['q'=>[]],['audit_q'=>str_repeat('x',201)],['q'=>"a\0b"],['state'=>'unknown'],['state'=>[]],['page'=>0],['page'=>'1 OR 1=1'],['audit_page'=>9999999],['page'=>[]],['q'=>"\xff"]] as $input){try{Q::filters($input);throw new LogicException('invalid filter accepted');}catch(InvalidArgumentException $e){}}
echo "PASS bounded query parsing and10 malformed search/page filters\n";
