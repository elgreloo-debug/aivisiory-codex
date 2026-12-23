<?php
declare(strict_types=1);
use AIVisiory\Research\ServiceDigest;
use AIVisiory\ServiceWorkbench\Catalog;
require_once 'tests/support/LargeDatasetFixture.php';
require_once 'src/Research/ServiceDigest.php';
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test')exit(77);
$f=new LargeDatasetFixture();
$db=$f->db;$t=$f->tenant;$u=$f->user;$p=$f->projects[0];
try{
    $tools=array_keys(array_filter(Catalog::all(),fn($tool)=>!isset($tool['parent_id'])));
    $insert=$db->prepare("INSERT INTO service_runs(tenant_id,project_id,user_id,service_id,request_key,input_sha256,analyzer_version,source,state,issues,report_json)
        VALUES (?,?,?,?,?,?,'fixture','USER_IMPORTED','PARTIAL',0,?)");
    $latest=[];
    $db->beginTransaction();
    for($i=0;$i<10000;$i++){
        $tool=$tools[$i%count($tools)];
        $insert->execute([$t,$p,$u,$tool,bin2hex(random_bytes(16)),random_bytes(32),json_encode([
            'project_id'=>$p,'service'=>$tool,'source'=>'USER_IMPORTED','status'=>'PARTIAL'
        ],JSON_THROW_ON_ERROR)]);
        $latest[$tool]=(int)$db->lastInsertId();
    }
    $db->commit();
    // Sample from a second connection so the probe never counts its own status-table scans.
    $probe=AIVisiory\Infrastructure\Db::connect();
    $connection=(int)$db->query('SELECT CONNECTION_ID()')->fetchColumn();
    $reads=static fn()=>(int)$probe->query("SELECT SUM(s.VARIABLE_VALUE) FROM performance_schema.status_by_thread s
        JOIN performance_schema.threads t ON t.THREAD_ID=s.THREAD_ID
        WHERE t.PROCESSLIST_ID=$connection AND s.VARIABLE_NAME LIKE 'Handler_read_%'")->fetchColumn();
    $start=$reads();
    $rows=ServiceDigest::read($db,$t,$u,$p);
    $cost=$reads()-$start;
    foreach($latest as $tool=>$id)if((int)($rows[$tool]['id']??0)!==$id)throw new RuntimeException('latest '.$tool);
    if(count($rows)!==35||$cost<35||$cost>1500)throw new RuntimeException("Excessive reads: $cost");
    echo "PASS 10000 rows, 35 latest reports, $cost handler reads\n";
}finally{
    if($db->inTransaction())$db->rollBack();
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$t]);
    $f->cleanup();
}
