<?php
declare(strict_types=1);
require_once __DIR__.'/../scripts/disposable_mysql.php';
$dir=sys_get_temp_dir().'/aiv-socket-test-'.bin2hex(random_bytes(6));
if(!mkdir($dir,0700)) throw new RuntimeException('Cannot create private test directory');
$probe="$dir/sock.probe";
$status=0;
try {
    file_put_contents($probe,'preserve');
    try {
        checkDisposableMysqlSocket($dir);
        throw new LogicException('Existing path must be rejected');
    } catch(RuntimeException $e) {
        if($e->getMessage()!=='MySQL socket probe already exists') throw $e;
    }
    if(file_get_contents($probe)!=='preserve') throw new RuntimeException('Existing path changed');
    unlink($probe);
    echo "PASS existing path preserved\n";
    try {
        checkDisposableMysqlSocket($dir);
        if(file_exists($probe)||is_link($probe)) throw new LogicException('Probe leaked');
        echo "PASS private UNIX socket available and cleaned up\n";
    } catch(RuntimeException $e) {
        if(!str_starts_with($e->getMessage(),'Local UNIX socket unavailable')) throw $e;
        if(file_exists($probe)||is_link($probe)) throw new LogicException('Failed probe leaked');
        echo "BLOCKED MySQL runtime: ",$e->getMessage(),"\n";
        $status=77;
    }
} finally {
    if(file_exists($probe)||is_link($probe)) unlink($probe);
    rmdir($dir);
}
exit($status);
