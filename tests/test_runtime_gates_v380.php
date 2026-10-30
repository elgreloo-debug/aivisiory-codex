<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$dest=tempnam(sys_get_temp_dir(),'runtime_gate_');
exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/scripts/audit_runtime_v380.php').' '.escapeshellarg($dest),$lines,$code);
if($code!==0)throw new RuntimeException('RUNTIME_AUDIT_FAILED');
$data=json_decode((string)file_get_contents($dest),true,512,JSON_THROW_ON_ERROR);unlink($dest);
foreach(['page_analyzer_html','mysql_migrations_jobs_billing','offline_registry_and_factor_contracts','oauth_token_crypto'] as $name){
 if(!isset($data['gates'][$name])||!is_bool($data['gates'][$name]['ready']))throw new RuntimeException('MISSING_GATE:'.$name);
 foreach($data['gates'][$name]['missing'] as $missing){if($data['requirements'][$missing]!==false)throw new RuntimeException('GATE_CONTRADICTION');}
}
if($data['claims']['real_html_tested']!==false||$data['claims']['mysql_integration_tested']!==false)throw new RuntimeException('FALSE_CERTIFICATION');
echo "PASS runtime gates and honest certification\n";
