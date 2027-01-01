<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{MonitorWorker,MonitoringStore,Store};
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/MonitorWorker.php';
require_once __DIR__.'/../../src/ServiceWorkbench/MonitoringStore.php';
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
function monitorCheck(bool $ok,string $reason):void {
    if(!$ok) throw new RuntimeException($reason);
}
$f=new LargeDatasetFixture();
$db=$f->db;
$t=$f->tenant;
$p=$f->projects[0];
$owner=$f->user;
$peer=$f->other;
try {
    monitorCheck(!(int)$db->query('SELECT COUNT(*) FROM service_monitor_rules WHERE is_active=1')->fetchColumn(),'Requires idle fixture');
    $save=fn(int $u,string $service,array $data)=>Store::save($db,$t,$u,$p,$service,$data,bin2hex(random_bytes(16)))['report_id'];
    $alerts=fn(int $u)=>MonitoringStore::page($db,$t,$u,$p,'alerts');
    $rules=fn()=>MonitoringStore::page($db,$t,$owner,$p,'rules')['items'][0];
    $due=fn()=>$db->prepare('UPDATE service_monitor_rules SET next_due_at=UTC_TIMESTAMP() WHERE tenant_id=?')->execute([$t]);
    $save($owner,'monitoring',['schedule'=>['rule_key'=>'low-gsc','source_service'=>'gsc','interval_seconds'=>60],
        'rules'=>[['id'=>'low','metric'=>'clicks','operator'=>'lt','threshold'=>5]]]);
    $gsc=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true,64,JSON_THROW_ON_ERROR)['inputs']['gsc'];
    $gsc['rows'][0]['url']='https://large.example/one';
    $gsc['rows'][1]['url']='https://large.example/two';
    $save($peer,'gsc',$gsc);
    monitorCheck(MonitorWorker::tick($db)['state']==='NO_NEW_SOURCE','peer data used without owner report');
    monitorCheck(!$alerts($owner)['total']&&$rules()['last_source_run_id']===null,'peer-only data exposed');
    $due();
    $low=$save($owner,'gsc',$gsc);
    $gsc['rows'][0]['clicks']=50;
    $high=$save($peer,'gsc',$gsc);
    $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$p]);
    monitorCheck(MonitorWorker::tick($db)['state']==='IDLE','archived rule evaluated');
    $db->prepare('UPDATE projects SET archived_at=NULL WHERE id=?')->execute([$p]);
    monitorCheck($rules()['last_source_run_id']===null,'archive changed source');
    $result=MonitorWorker::tick($db);
    monitorCheck($result['state']==='EVALUATED'&&$result['new_alerts']===1,'wrong report selected');
    monitorCheck((int)$rules()['last_source_run_id']===$low,'wrong source id');
    $list=$alerts($owner);
    monitorCheck($list['total']===1&&(int)$list['items'][0]['run_id']===$low,'owner alert missing');
    monitorCheck($alerts($peer)['total']===0,'private alert visible to peer');
    $findAlert=fn(int $u)=>MonitoringStore::page($db,$t,$u,$p,'alerts',1,['q'=>'low-gsc','sort'=>'rule']);
    monitorCheck($findAlert($owner)['items'][0]['rule_name']==='low-gsc'&&!$findAlert($peer)['total'],'private rule search');
    // Old worker versions could bind a rule to another member's data.
    $db->prepare('UPDATE service_monitor_rules SET last_source_run_id=? WHERE tenant_id=?')->execute([$high,$t]);
    $db->prepare('UPDATE service_alerts SET run_id=? WHERE tenant_id=?')->execute([$high,$t]);
    monitorCheck($rules()['last_source_run_id']===null,'legacy source id visible');
    monitorCheck(!$alerts($owner)['total']&&!$alerts($peer)['total'],'legacy mismatch visible');
    $db->prepare('UPDATE service_alerts SET run_id=? WHERE tenant_id=?')->execute([$low,$t]);
    $due();
    monitorCheck(MonitorWorker::tick($db)['new_alerts']===0,'duplicate after repair');
    $due();
    monitorCheck(MonitorWorker::tick($db)['state']==='NO_NEW_SOURCE','duplicate after replay');
    $manual=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true,64,JSON_THROW_ON_ERROR)['inputs']['monitoring'];
    $save($owner,'monitoring',$manual);
    monitorCheck($alerts($owner)['total']===2 && $alerts($peer)['total']===1,'manual project notice scope changed');
    $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$owner]);
    $due();
    monitorCheck(MonitorWorker::tick($db)['state']==='ACCESS_REVOKED','revocation missed');
    monitorCheck(MonitorWorker::tick($db)['state']==='IDLE','revoked monitor active');
    echo "PASS private scheduled alerts, archive and restore, legacy mismatch, replay and revoked access\n";
}finally{
    if($db->inTransaction())$db->rollBack();
    foreach(['service_alerts','service_monitor_rules','service_runs'] as $table)
        $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
    $f->cleanup();
}
