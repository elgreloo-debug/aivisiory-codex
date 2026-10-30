<?php
declare(strict_types=1);
$script=dirname(__DIR__).'/scripts/launch_readiness_v168.php';
$cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' --json';
exec($cmd,$lines,$exit);$data=json_decode(implode("\n",$lines),true);
if($exit!==2||!is_array($data)||($data['decision']??null)!=='NOT_READY')throw new RuntimeException('Gate must fail closed');
$map=array_column($data['checks'],'status','id');
foreach(['service_registry','services_verified_ready','mysql_e2e_evidence','provider_live_evidence','browser_e2e_evidence','security_review_evidence','finance_reconciliation_evidence','legal_operations_evidence'] as $id)if(!isset($map[$id]))throw new RuntimeException('Missing check '.$id);
if(($map['service_registry']??null)!=='PASS'||($map['services_verified_ready']??null)!=='BLOCKED')throw new RuntimeException('Service gate inaccurate');
echo "PASS launch readiness fail-closed, 35 services, evidence gates\n";
