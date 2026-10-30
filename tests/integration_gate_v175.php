<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/scripts/integration_gate_v175.php');
exec($cmd.' 2>&1',$lines,$code);
if(!in_array($code,[0,77],true))throw new RuntimeException('Unexpected gate exit');
$data=json_decode(implode("\n",$lines),true,512,JSON_THROW_ON_ERROR);
if(($data['version']??null)!=='v175')throw new RuntimeException('Bad version');
foreach(['pdo_mysql','dom','mbstring','curl'] as $name)if(!is_bool($data['extensions'][$name]??null))throw new RuntimeException('Bad extension gate');
if(($data['groq']['live_request_executed']??null)!==false)throw new RuntimeException('Live call not allowed');
if(($data['integration_environment_ready']??null)!==($code===0))throw new RuntimeException('Exit code mismatch');
echo "PASS integration gate correctly distinguishes readiness from a real test\n";
