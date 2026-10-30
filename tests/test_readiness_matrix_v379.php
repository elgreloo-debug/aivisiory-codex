<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/scripts/build_readiness_matrix_v379.php').' '.escapeshellarg(sys_get_temp_dir().'/aivisiory_readiness_'.getmypid().'.json');
exec($cmd,$lines,$exit);
if($exit!==0)throw new RuntimeException('MATRIX_GENERATOR_FAILED');
$path=sys_get_temp_dir().'/aivisiory_readiness_'.getmypid().'.json';
$data=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);@unlink($path);
if(count($data['factors'])!==349||count($data['services'])!==35)throw new RuntimeException('MATRIX_SIZE_INVALID');
$mapped=array_filter($data['factors'],fn($f)=>count($f['measurement_sources'])>0);
if(count($mapped)!==$data['summary']['static_factor_mappings'])throw new RuntimeException('MAPPING_COUNT_MISMATCH');
foreach($data['services'] as $service){if($service['launch_ready']!==false||$service['end_to_end_tested']!==false)throw new RuntimeException('UNVERIFIED_LAUNCH_CLAIM');}
foreach($data['factors'] as $factor){if($factor['certified']!==false||$factor['runtime_tested']!==false)throw new RuntimeException('UNVERIFIED_FACTOR_CLAIM');}
echo "PASS readiness matrix 349 factors, 35 services, conservative statuses\n";
