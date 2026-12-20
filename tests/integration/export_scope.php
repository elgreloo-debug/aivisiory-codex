<?php
declare(strict_types=1);
use AIVisiory\Security\Security;
use AIVisiory\LocalAnalysis\LocalReportStore;
use AIVisiory\PageSet\PageSetStore;
use AIVisiory\ServiceWorkbench\Store;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/PageSet/PageSetStore.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
$f=new LargeDatasetFixture();
$db=$f->db;
$t=$f->tenant;
$p=$f->projects[0];
$second=null;
try {
    $pages=[];
    foreach (['first','second'] as $path) {
        $url='https://large.example/'.$path;
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
            ->execute([$t,$p,$url,hash('sha256',$url,true)]);
        $pages[]=['url_id'=>(int)$db->lastInsertId(),'html'=>'<html><body><main>Sample article about city cycling with more than forty characters.</main></body></html>'];
    }
    $sessions=[];
    foreach ([$f->user,$f->other] as $u) {
        session_id('');
        session_start(Security::sessionOptions(false));
        $_SESSION=['user_id'=>$u,'tenant_id'=>$t,'credentials_version'=>1,'authenticated_at'=>time(),'last_seen_at'=>time()];
        $sid=session_id();
        session_write_close();
        $set=PageSetStore::save($db,$t,$u,$p,$pages,bin2hex(random_bytes(16)));
        $data=['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-01-02','value'=>80]]];
        $service=Store::save($db,$t,$u,$p,'decline_detection',$data,bin2hex(random_bytes(16)));
        $local=LocalReportStore::save($db,$t,$u,$p,$pages[0]['url_id'],$pages[0]['html'],bin2hex(random_bytes(16)));
        // Exercise a historical capture directly. No network transport is instantiated.
        $capture=['source'=>'CONTROLLED_HTTP_TEST','status'=>'SERVER_CAPTURE_ANALYZED',
            'diagnostics'=>['comparison'=>['status'=>'NO_BASELINE']]];
        if ($sessions) $capture['diagnostics']['comparison']=['baseline_report_id'=>$sessions[0]['network'],'status'=>'LEGACY'];
        $db->prepare("INSERT INTO network_analysis_runs
            (tenant_id,project_id,url_id,user_id,request_key,input_sha256,state,source,analyzer_version,issues,report_json)
            VALUES(?,?,?,?,?,?,'COMPLETE','CONTROLLED_HTTP_TEST','fixture',0,?)")
            ->execute([$t,$p,$pages[0]['url_id'],$u,bin2hex(random_bytes(16)),random_bytes(32),json_encode($capture,JSON_THROW_ON_ERROR)]);
        $sessions[]=['sid'=>$sid,'network'=>(int)$db->lastInsertId(),'local'=>$local['report_id'],'page_set'=>$set['report_id'],'service'=>$service['report_id']];
    }
    $latest=PageSetStore::save($db,$t,$f->user,$p,$pages,bin2hex(random_bytes(16)))['report_id'];
    $latestLocal=LocalReportStore::save($db,$t,$f->user,$p,$pages[0]['url_id'],$pages[0]['html'],bin2hex(random_bytes(16)))['report_id'];
    // Same hostname in another workspace. One user belongs to both.
    $second=new LargeDatasetFixture();
    $db->prepare("INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,'owner')")
       ->execute([$second->tenant,$f->user]);
    $db->prepare("INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)")
       ->execute([$second->tenant,$second->projects[0],$f->user]);
    $outside=[];
    foreach ([$second->user,$f->user] as $u) {
        session_id('');
        session_start(Security::sessionOptions(false));
        $_SESSION=['user_id'=>$u,'tenant_id'=>$second->tenant,'credentials_version'=>1,'authenticated_at'=>time(),'last_seen_at'=>time()];
        $outside[]=['sid'=>session_id()];
        session_write_close();
    }
    fwrite(STDOUT,json_encode([$sessions,$p,$f->projects[1],$latest,$latestLocal,$outside,$second->projects[0]],JSON_THROW_ON_ERROR)."\n");
    while (($line=fgets(STDIN))!==false) {
        switch(trim($line)){
            case 'archive':
            case 'restore':
                $db->prepare('UPDATE projects SET archived_at=? WHERE id=? AND tenant_id=?')
                    ->execute([trim($line)==='archive'?gmdate('Y-m-d H:i:s'):null,$p,$t]);
                break;
            case 'revoke':
                $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')
                    ->execute([$p,$f->user]);
                break;
            case 'legacy':
                $db->prepare("UPDATE local_page_reports SET report_json=JSON_SET(report_json,'$.diagnostics.comparison.baseline_report_id',CAST(? AS UNSIGNED)) WHERE id=? AND tenant_id=?")
                    ->execute([$sessions[1]['local'],$latestLocal,$t]);
                $db->prepare("UPDATE page_set_reports SET report_json=JSON_SET(report_json,'$.comparison.baseline_report_id',CAST(? AS UNSIGNED)) WHERE id=? AND tenant_id=?")
                    ->execute([$sessions[1]['page_set'],$latest,$t]);
                break;
            default: throw new RuntimeException('Unexpected command');
        }
        fwrite(STDOUT,"ok\n");
    }
} finally {
    foreach (['user_notifications','local_page_reports','network_analysis_runs','page_set_reports','service_runs','project_urls'] as $table)
        $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
    $second?->cleanup();
    $f->cleanup();
}
