<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\BatchImport as Batch;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
$f=new LargeDatasetFixture();
$db=$f->db;
$args=[$db,$f->tenant,$f->user,$f->projects[0]];
try {
    $id=Batch::create(...[...$args,'gsc',['start'=>'2026-10-01','end'=>'2026-10-31'],bin2hex(random_bytes(16))])['id'];
    $scope=[...$args,$id];
    $reads=['list'=>fn()=>Batch::listing(...$args),'status'=>fn()=>Batch::status(...$scope)];
    $before=array_map(fn($read)=>$read(),$reads);
    if ($before['list']['items']!==[$before['status']] || $before['status']['id']!==$id)
        throw new RuntimeException('Missing active import');
    $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$args[3]]);
    $allowed=[];
    foreach ($reads as $action=>$read) {
        try { $read(); $allowed[]=$action; }
        catch (RuntimeException $e) { if ($e->getMessage()!=='FORBIDDEN') throw $e; }
    }
    $db->prepare('UPDATE projects SET archived_at=NULL WHERE id=?')->execute([$args[3]]);
    if ($allowed) throw new RuntimeException('Archived import accessible via '.implode(', ',$allowed));
    if ($before!==array_map(fn($read)=>$read(),$reads)) throw new RuntimeException('Restored import changed');
    echo "PASS batch status and listing before, during and after archive\n";
} finally {
    $db->prepare('DELETE FROM service_import_sessions WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
