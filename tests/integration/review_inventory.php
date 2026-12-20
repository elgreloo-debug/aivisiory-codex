<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/ReviewInventory.php';
use AIVisiory\DataLifecycle\ReviewInventory;
$f=new LargeDatasetFixture();
$db=$f->db;
try{
    $db->exec("SET SESSION time_zone='+00:00'");
    $db->exec('SET timestamp=1800000000');
    $count=static function()use($db){
        $r=ReviewInventory::count($db);
        if(!$r['read_only']||$r['deletion_authorized']||count($r['categories'])!==4)throw new RuntimeException('must not authorize deletion');
        foreach($r['categories'] as $c)if($c['days']!==180)throw new RuntimeException('review days');
        return $r['categories']['logs']['at_or_over_threshold']['data_deletion_events'];
    };
    $snapshots=static fn()=>ReviewInventory::count($db)['categories']['reports']['at_or_over_threshold']['google_serp_snapshots'];
    $prior=$snapshots();
    $stmt=$db->prepare('INSERT INTO google_serp_snapshots(request_hash,tenant_id,user_id,project_id,hostname,requested_at) VALUES(?,?,?,?,?,FROM_UNIXTIME(?))');
    foreach([-1,0,1] as $offset)$stmt->execute([random_bytes(32),$f->tenant,$f->user,$f->projects[0],'large.example',1800000000-180*86400+$offset]);
    if ($snapshots()!==$prior+2 || $snapshots()!==$prior+2) throw new RuntimeException('SERP review boundary');
    $inventory=ReviewInventory::count($db);
    $tables=[];
    foreach ($inventory['categories'] as $category) {
        $tables=array_merge($tables,array_keys($category['at_or_over_threshold']));
    }
    if(count($tables)!==35||count(array_unique($tables))!==35)throw new RuntimeException('review coverage');
    $network=static fn()=>ReviewInventory::count($db)['categories']['reports']['at_or_over_threshold']['network_analysis_runs'];
    $start=$network();
    $url='https://large.example/review';
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$f->tenant,$f->projects[0],$url,hash('sha256',$url,true)]);
    $id=(int)$db->lastInsertId();
    $networkRow=$db->prepare("INSERT INTO network_analysis_runs
        (tenant_id,project_id,url_id,user_id,request_key,input_sha256,state,source,analyzer_version,issues,report_json,created_at)
        VALUES(?,?,?,?,?,?,'COMPLETE','CONTROLLED_HTTP_TEST','fixture',0,'{}',FROM_UNIXTIME(?))");
    foreach([-1,0,1] as $offset)$networkRow->execute([$f->tenant,$f->projects[0],$id,$f->user,
        bin2hex(random_bytes(16)),random_bytes(32),1800000000-180*86400+$offset]);
    if($network()!==$start+2||$network()!==$start+2)throw new RuntimeException('network review boundary');
    $base=$count();
    $insert=$db->prepare("INSERT INTO data_deletion_events(tenant_id,scope,subject_id,action,request_key,plan_sha256,result_json,recorded_at)
        VALUES(?,'PROJECT',?,'HOLD_SET',?,?,'{}',FROM_UNIXTIME(?))");
    foreach([-1,0,1] as $offset)$insert->execute([$f->tenant,$f->projects[0],bin2hex(random_bytes(16)),str_repeat('a',64),1800000000-180*86400+$offset]);
    if($count()!==$base+2||$count()!==$base+2)throw new RuntimeException('threshold mismatch');
    $q=$db->prepare('SELECT COUNT(*) FROM data_deletion_events WHERE tenant_id=?');
    $q->execute([$f->tenant]);
    if((int)$q->fetchColumn()!==3)throw new RuntimeException('unexpected data change');
    echo "PASS 35 storage tables, four groups, 180-day boundary and read-only replay\n";
}finally{
    $db->exec('SET timestamp=0');
    $db->prepare('DELETE FROM network_analysis_runs WHERE tenant_id=?')->execute([$f->tenant]);
    $db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
