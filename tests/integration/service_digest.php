<?php
declare(strict_types=1);
require_once 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
require_once 'src/Research/ServiceDigest.php';
require_once 'src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
use AIVisiory\Research\ServiceDigest;

$f=new LargeDatasetFixture();
$db=$f->db;$tenant=$f->tenant;$user=$f->user;[$project,$second]=$f->projects;
try{
    $save=fn($u,$p,$tool)=>Store::save($db,$tenant,$u,$p,$tool,[],bin2hex(random_bytes(16)),'ru')['report_id'];
    $read=fn()=>ServiceDigest::read($db,$tenant,$user,$project);
    $save($user,$second,'ga4');
    $save($f->other,$project,'gsc');
    if($read()!==[])throw new RuntimeException('cross-scope');
    $save($user,$project,'ga4');
    $id=$save($user,$project,'ga4');
    $save($f->other,$project,'ga4');
    $rows=$read();
    foreach(['ru','uk','en'] as $locale){
        $lead=explode('<details>',ServiceDigest::render($rows,$project,$locale))[0];
        if(!str_contains($lead,'service_report_id='.$id.'#service-content')||str_contains($lead,'from_report='))throw new RuntimeException('incomplete report requires inputs');
    }
    if(count($rows)!==1||(int)$rows['ga4']['id']!==$id||!str_contains(ServiceDigest::render($rows,$project,'ru'),'Добавьте данные'))throw new RuntimeException('latest report');
    $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$project,$user]);
    try{$read();throw new RuntimeException('revocation');}catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
    echo "PASS MySQL scope, latest report, incomplete data and revoked access\n";
}finally{
    $db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$tenant]);
    $f->cleanup();
}
