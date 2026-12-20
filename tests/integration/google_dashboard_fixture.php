<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||getenv('DASHBOARD_ADDRESS')!=='127.0.0.1:8123')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;

ob_start(); // Session cleanup in finally must run before CLI output is flushed.
$f=new LargeDatasetFixture();
$db=$f->db;
try{
    $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$f->tenant,'revoked.example']);
    $revoked=(int)$db->lastInsertId();
    $f->projects[]=$revoked;
    $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id,revoked_at) VALUES(?,?,?,UTC_TIMESTAMP())')
        ->execute([$f->tenant,$revoked,$f->user]);
    $db->prepare('INSERT INTO projects(tenant_id,hostname,archived_at) VALUES(?,?,UTC_TIMESTAMP())')
        ->execute([$f->tenant,'archived.example']);
    $archived=(int)$db->lastInsertId();
    $f->projects[]=$archived;
    $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')
        ->execute([$f->tenant,$archived,$f->user]);
    putenv('ARCHIVED_PROJECT='.$archived);
    session_start(Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    putenv('SID='.session_id());
    session_write_close();
    putenv('PROJECT='.$f->projects[0]);
    putenv('OTHER='.$f->projects[1]);
    putenv('REVOKED='.$revoked);
    // Dedicated loopback test server. Do not follow OAuth redirects.
    $testEnv = array_merge(getenv(), [
        'AIVISIORY_LOCAL_GOOGLE_READ'=>'YES',
        'AIVISIORY_GOOGLE_CLIENT_ID'=>'fixture.apps.googleusercontent.com',
        'AIVISIORY_GOOGLE_CLIENT_SECRET'=>'fixture-secret-only',
        'AIVISIORY_GOOGLE_REDIRECT_URI'=>'http://localhost:8124/aivisiory/oauth/google/callback',
        'AIVISIORY_TOKEN_ENCRYPTION_KEY'=>base64_encode(random_bytes(32)),
    ]);
    $local = proc_open([PHP_BINARY,'-d','session.save_path='.session_save_path(),'-S','127.0.0.1:8124',
        '-t','public','scripts/dev_router.php'],[['file','/dev/null','r'],['file','/dev/null','w'],
        ['file','/dev/null','w']],$pipes,dirname(__DIR__,2),$testEnv);
    if(!is_resource($local))throw new RuntimeException('Google HTTP fixture');
    try{
        usleep(300000);
        if(!proc_get_status($local)['running'])throw new RuntimeException('Port 8124');
        passthru('node tests/integration/google_seo.cjs',$exit);
        if($exit!==0)throw new RuntimeException('Google SEO browser test failed');
    }finally{proc_terminate($local);proc_close($local);}
    passthru('node tests/integration/google_dashboard.cjs',$exit);
    if($exit!==0)throw new RuntimeException("metrics test failed");
    if(getenv('GOOGLE_TEST_ONLY')==='YES')return;
    require_once __DIR__."/../support/NetworkArchiveFixture.php";
    try{
        NetworkArchiveFixture::seed($f);
        passthru("node tests/integration/network_archive.cjs",$exit);
        if($exit!==0)throw new RuntimeException("archive test failed");
    }finally{NetworkArchiveFixture::cleanup($f);}
    require_once __DIR__."/../support/JobHistoryFixture.php";
    try{
        JobHistoryFixture::seed($f);
        passthru("node tests/integration/job_history.cjs",$exit);
        if($exit!==0)throw new RuntimeException("job history test failed");
    }finally{JobHistoryFixture::cleanup($f);}
    require_once __DIR__.'/../../src/Growth/ActionTracker.php';
    $save=static function(int $n)use($db,$f){
        $url='https://large.example/task/'.$n;
        return AIVisiory\Growth\ActionTracker::save($db,$f->tenant,$f->user,$f->projects[0],[
            'id'=>substr(hash('sha256','CTR_REVIEW|'.$url),0,20),'kind'=>'CTR_REVIEW','url'=>$url,
            'verification'=>['baseline'=>['source'=>'GSC','clicks'=>2,'impressions'=>200,'average_position'=>5]]]);
    };
    for($i=1;$i<=60;$i++)$saved=$save($i);
    if($save(60)['id']!==$saved['id'])throw new RuntimeException('Duplicate action');
    $db->prepare("UPDATE growth_actions SET status='IMPLEMENTED' WHERE tenant_id=? AND url=?")->execute([$f->tenant,"https://large.example/task/1"]);
    putenv('LAST_ACTION='.$saved['id']);
    passthru('node tests/integration/growth_dashboard.cjs',$exit);
    $check=$db->prepare("SELECT COUNT(*),SUM(status='PLANNED') FROM growth_actions WHERE tenant_id=?");
    $check->execute([$f->tenant]);
    if(array_map('intval',$check->fetch(PDO::FETCH_NUM))!==[60,6])throw new RuntimeException('Unexpected writes after growth scenarios');
    $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$f->projects[0]]);
    foreach([fn()=>$save(61),fn()=>AIVisiory\Growth\ActionTracker::changeStatus(
        $db,$f->tenant,$f->user,$f->projects[0],$saved['id'],'PLANNED','DISMISSED')] as $write){
        try{$write();throw new LogicException('Archive accepted a write');}
        catch(RuntimeException $error){
            if($error->getMessage()!=='FORBIDDEN'||$db->inTransaction())throw $error;
        }
    }
    echo "PASS archived project rejects save and transition, no pending transaction\n";
}finally{
    $db->prepare("DELETE FROM growth_actions WHERE tenant_id=?")->execute([$f->tenant]);
    if(session_id()!==''){session_start(Security::sessionOptions(false));session_destroy();}
    $created=$db->prepare("SELECT id FROM projects WHERE tenant_id=? AND hostname IN ('new-google-en.example','new-google-ru.example','new-google-ua.example')");
    $created->execute([$f->tenant]);
    foreach($created->fetchAll(PDO::FETCH_COLUMN) as $id)$f->projects[]=(int)$id;
    $f->cleanup();
}
exit($exit);
