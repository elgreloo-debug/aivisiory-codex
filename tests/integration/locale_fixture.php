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
    session_start(Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    putenv('SID='.session_id());
    session_write_close();
    putenv('PROJECT='.$f->projects[0]);
    passthru('node tests/integration/locale_access.cjs',$exit);
    if($exit!==0)throw new RuntimeException('browser checks');
}finally{
    if(session_id()!==''){session_start(Security::sessionOptions(false));$_SESSION=[];session_destroy();}
    $f->cleanup();
}
