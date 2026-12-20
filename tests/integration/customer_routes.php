<?php
declare(strict_types=1);
use AIVisiory\Security\Security;
use AIVisiory\LocalAnalysis\LocalReportStore;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/LocalAnalysis/LocalReportStore.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
$f=new LargeDatasetFixture();
try {
    $sessions=[];
    foreach ([$f->user,$f->other] as $user) {
        session_id('');
        session_start(Security::sessionOptions(false));
        $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$user,'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32)),
            'authenticated_at'=>time(),'last_seen_at'=>time()];
        $sessions[]=session_id();
        session_write_close();
    }
    $p=$f->projects[0];
    $url='https://large.example/review';
    $f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
    $id=(int)$f->db->lastInsertId();
    $html='<html><body><main>This sample is used for the private customer workspace URL checks.</main></body></html>';
    $report=LocalReportStore::save($f->db,$f->tenant,$f->user,$p,$id,$html,bin2hex(random_bytes(16)));
    echo json_encode([$sessions,$p,$report['report_id'],$id],JSON_THROW_ON_ERROR),"\n";
    fgets(STDIN);
} finally {
    foreach (['user_notifications','local_page_reports','project_urls'] as $table)
        $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
