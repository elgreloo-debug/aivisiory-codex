<?php
declare(strict_types=1);
$script=__DIR__.'/../scripts/mysql_integration_smoke_v177.php';
$code=file_get_contents($script);
foreach (['AIVISIORY_DISPOSABLE_DB','aivisiory_integration_test','beginTransaction','rollBack','recommendations','tenant_id','MYSQL_SERVER_VERSION_UNSUPPORTED','MySqlServerPolicy::accepts','DISPOSABLE_MYSQL_CONNECTION_NOT_CONFIGURED'] as $needle) {
 if (!str_contains($code,$needle)) {fwrite(STDERR,"FAIL missing $needle\n");exit(1);}
}
$cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg($script);
$env=['AIVISIORY_DSN'=>'','AIVISIORY_DISPOSABLE_DB'=>'NO'];
$p=proc_open($cmd,[1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),$env);
if (!is_resource($p)) exit(1);
$out=stream_get_contents($pipes[1]); fclose($pipes[1]); fclose($pipes[2]);
$rc=proc_close($p);$data=json_decode($out,true);
if ($rc!==77 || ($data['status']??'')!=='BLOCKED') {fwrite(STDERR,"FAIL fail-closed gate\n");exit(1);}
echo "PASS MySQL-only integration smoke contract and safe missing-credentials gate\n";
