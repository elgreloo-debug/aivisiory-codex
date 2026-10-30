<?php
declare(strict_types=1);
$root=dirname(__DIR__);
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/scripts/build_gap_plan_v380.php'),$output,$exit);
if($exit!==0)throw new RuntimeException('GAP_PLAN_FAILED');
$data=json_decode((string)file_get_contents($root.'/verification/v380/gap_plan.json'),true,512,JSON_THROW_ON_ERROR);
if(count($data['factors'])!==349||count($data['services'])!==35)throw new RuntimeException('REGISTRY_DRIFT');
if($data['summary']['tests_executed']!==320)throw new RuntimeException('TEST_INVENTORY_DRIFT');
if($data['summary']['runtime_failures']+$data['summary']['explicit_nonzero_skips']!==$data['summary']['tests_nonzero'])throw new RuntimeException('TEST_CLASSIFICATION_LOST');
foreach($data['services'] as $service)if($service['verified_end_to_end'])throw new RuntimeException('FALSE_SERVICE_CLAIM');
echo "PASS gap plan, full inventory, honest test classification\n";
