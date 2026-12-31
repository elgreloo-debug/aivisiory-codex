<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$s=json_decode(file_get_contents($root.'/config/services.json'),true,512,JSON_THROW_ON_ERROR);
$c=json_decode(file_get_contents($root.'/config/service_execution_contracts_v42.json'),true,512,JSON_THROW_ON_ERROR);
$a=json_decode(file_get_contents($root.'/SERVICE_IMPLEMENTATION_AUDIT_v151.json'),true,512,JSON_THROW_ON_ERROR);
if(count($s)!==35||count($c)!==35||count($a['services'])!==35)throw new RuntimeException('Expected 35 services/contracts/audit rows');
$ids=array_column($s,'id');$audited=array_column($a['services'],'id');
if(count(array_unique($ids))!==35||$ids!==$audited)throw new RuntimeException('Inventory mismatch');
foreach($s as $item)if(($item["status"]??null)!=="local_partial")throw new RuntimeException("Unreviewed service state: ".$item["id"]);
foreach($a['services'] as $row){foreach($row['evidence_files'] as $path){if(!is_file($root.'/'.$path))throw new RuntimeException('Missing code: '.$path);}if($row['live_api_verified']!==false||$row['billing_e2e_verified']!==false)throw new RuntimeException('Unsupported readiness claim');}
echo "PASS 35/35 registry and evidence references; zero unsupported readiness claims\n";
