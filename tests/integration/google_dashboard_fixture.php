<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||getenv('DASHBOARD_ADDRESS')!=='127.0.0.1:8123')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;

$f=new LargeDatasetFixture();
$db=$f->db;
try{
    $db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')->execute([$f->tenant,'revoked.example']);
    $revoked=(int)$db->lastInsertId();
    $f->projects[]=$revoked;
    $db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id,revoked_at) VALUES(?,?,?,UTC_TIMESTAMP())')
        ->execute([$f->tenant,$revoked,$f->user]);
    session_start(Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    putenv('SID='.session_id());
    session_write_close();
    putenv('PROJECT='.$f->projects[0]);
    putenv('OTHER='.$f->projects[1]);
    putenv('REVOKED='.$revoked);
    passthru('node tests/integration/google_dashboard.cjs',$exit);
}finally{
    if(session_id()!==''){session_start(Security::sessionOptions(false));session_destroy();}
    $f->cleanup();
}
exit($exit);
