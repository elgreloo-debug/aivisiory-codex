<?php
declare(strict_types=1);
$script = dirname(__DIR__).'/scripts/launch_gate_v116.php';
assert(is_file($script));
$cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' --json';
exec($cmd, $lines, $code);
$data=json_decode(implode("\n",$lines),true);
assert(is_array($data));
assert(($data['status']??null)==='NOT_READY');
assert($code===2);
assert(($data['side_effects']??null)===false);
assert(count($data['checks']??[])>=15);
assert(in_array('platform_admin_isolated',array_column(array_filter($data['checks'],static fn($x)=>$x['pass']),'check'),true));
echo "PASS launch gate read-only and fail-closed\n";
