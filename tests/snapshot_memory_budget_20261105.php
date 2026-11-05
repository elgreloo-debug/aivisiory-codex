<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/SnapshotMemoryBudget.php';
use AIVisiory\Operations\SnapshotMemoryBudget as B;
foreach(['128M'=>134217728,'2G'=>2147483648,'1024K'=>1048576,'1048576'=>1048576,'-1'=>PHP_INT_MAX] as $input=>$expected)if(B::bytes((string)$input)!==$expected)throw new RuntimeException('memory units');
$prior=ini_set('memory_limit','32M');try{try{B::assertCapacity(16777216);throw new LogicException('insufficient budget accepted');}catch(LengthException $e){if($e->getMessage()!=='BACKUP_MEMORY_BUDGET_EXCEEDED')throw $e;}B::assertCapacity(100);}finally{ini_set('memory_limit',$prior);}
echo "PASS memory limit parsing and fail-before-allocation budget\n";
