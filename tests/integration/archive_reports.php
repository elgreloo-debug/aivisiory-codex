<?php
declare(strict_types=1);
use AIVisiory\Growth\ActionTracker as Actions;
use AIVisiory\Seo\ProjectComparisonReportStore as Reports;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Growth/ActionTracker.php';
require_once __DIR__.'/../../src/Seo/ProjectComparisonReportStore.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);

function checkReports(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function denyReports(array $operations,string $expected='FORBIDDEN'): void {
    $allowed=[];
    foreach ($operations as $key=>$op) {
        try { $op(); $allowed[]=$key; }
        catch (RuntimeException $e) { if ($e->getMessage()!==$expected) throw $e; }
    }
    checkReports(!$allowed,'Unexpected access to '.implode(', ',$allowed));
}
$f=new LargeDatasetFixture();
$db=$f->db;
[$p,$second]=$f->projects;
$t=$f->tenant;
$u=$f->user;
try {
    $url='https://large.example/article';
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$t,$p,$url,hash('sha256',$url,true)]);
    $target=(int)$db->lastInsertId();
    // Seed only the persisted fields used on reads. No HTML fetch or provider request.
    $db->prepare("INSERT INTO project_comparison_reports
        (tenant_id,project_id,user_id,target_url_id,base_report_id,comparison_mode,request_key,input_sha256,source,report_json)
        VALUES(?,?,?,?,1,'links',?,?,'USER_SUPPLIED_PROJECT_PAGE_LINKS',?)")
        ->execute([$t,$p,$u,$target,bin2hex(random_bytes(16)),random_bytes(32),
            json_encode(['url'=>$url,'source'=>'LIVE_HTML'],JSON_THROW_ON_ERROR)]);
    $id=(int)$db->lastInsertId();
    $action=['id'=>substr(hash('sha256','CTR_REVIEW|'.$url),0,20),'kind'=>'CTR_REVIEW','url'=>$url,
        'verification'=>['baseline'=>['source'=>'GSC','impressions'=>200,'clicks'=>10,'average_position'=>6]]];
    $aid=Actions::save($db,$t,$u,$p,$action)['id'];
    $reads=[
        'recommendations'=>fn()=>Actions::list($db,$t,$u,$p),
        'history'=>fn()=>Reports::listForUser($db,$t,$p,$u),
        'comparison'=>fn()=>Reports::get($db,$t,$p,$u,$id)
    ];
    $operations=$reads+[
        'save'=>fn()=>Actions::save($db,$t,$u,$p,$action),
        'change'=>fn()=>Actions::changeStatus($db,$t,$u,$p,$aid,'SUGGESTED','PLANNED')
    ];
    $before=array_map(fn($read)=>$read(),$reads);
    checkReports((int)$before['recommendations'][0]['id']===$aid && (int)$before['history'][0]['id']===$id
        && $before['comparison']['report']['url']===$url,'Invalid active scope');
    checkReports(!Reports::listForUser($db,$t,$p,$f->other) && !Actions::list($db,$t,$u,$second),'Scope mismatch');
    denyReports(['other user'=>fn()=>Reports::get($db,$t,$p,$f->other,$id),
        'other project'=>fn()=>Reports::get($db,$t,$second,$u,$id)],'COMPARISON_REPORT_NOT_FOUND');
    foreach (['projects'=>['archived_at','id=?',[$p]],
        'project_memberships'=>['revoked_at','project_id=? AND user_id=?',[$p,$u]],
        'tenant_memberships'=>['revoked_at','tenant_id=? AND user_id=?',[$t,$u]]] as $table=>[$column,$where,$args]) {
        $db->prepare("UPDATE $table SET $column=UTC_TIMESTAMP() WHERE $where")->execute($args);
        denyReports($operations);
        $db->prepare("UPDATE $table SET $column=NULL WHERE $where")->execute($args);
        checkReports($before===array_map(fn($read)=>$read(),$reads),'Unexpected change after '.$table);
    }
    checkReports($operations['change']() && !$operations['change'](),'Expected one successful status update');
    echo "PASS recommendations and private comparisons, isolation, archive, project and tenant revocation, restore and replay\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    foreach (['growth_actions','project_comparison_reports','project_urls'] as $table)
        $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
    $f->cleanup();
}
