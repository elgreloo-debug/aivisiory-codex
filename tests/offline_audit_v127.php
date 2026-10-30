<?php
declare(strict_types=1);
$script=dirname(__DIR__).'/scripts/audit_offline_v127.php';
assert(is_file($script));
$command=escapeshellarg(PHP_BINARY).' '.escapeshellarg($script);
exec($command.' 2>&1',$lines,$status);
assert($status===0,implode("\n",$lines));
$result=json_decode(implode("\n",$lines),true,512,JSON_THROW_ON_ERROR);
assert($result['status']==='PASS');
assert($result['checks']>=200);
assert($result['routes']>=35);
assert($result['services']===35);
assert($result['migrations']>=19);
echo "PASS offline audit v127\n";
