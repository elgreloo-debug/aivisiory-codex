<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/BatchImport.php';
use AIVisiory\ServiceWorkbench\BatchImport as B;
foreach([['x',['start'=>'2026-01-01','end'=>'2026-01-02']],['gsc',['start'=>'2026-02-30','end'=>'2026-03-02']],['ga4',['start'=>'2026-01-01','end'=>'2026-01-02']],['gsc',['start'=>'2026-01-02','end'=>'2026-01-01']],['gsc',['start'=>'2026-01-01','end'=>'2026-01-02','ignored'=>1]]] as [$service,$data])try{B::metadata($service,$data);throw new LogicException('bad metadata accepted');}catch(InvalidArgumentException $e){}
assert(B::metadata('ga4',['start'=>'2026-01-01','end'=>'2026-01-02','currency'=>'USD'])['currency']==='USD');echo "PASS strict import service/period/currency/metadata contract\n";
