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
    require_once __DIR__."/../support/Pair33.php";
    require_once __DIR__."/../support/Resources33.php";
    require_once __DIR__."/../support/Focus33.php";
    require_once __DIR__."/../support/Signals33.php";
    require_once __DIR__."/../support/FormsGeo33.php";
    require_once __DIR__."/../support/Access33.php";
    putenv("PAIR33=".json_encode(pair33()+resources33()+focus33()+signals33()+formsGeo33()+access33(),JSON_THROW_ON_ERROR));
    if(getenv('BATCH10')==='1'){
        require_once __DIR__.'/../support/Batch10.php';
        putenv('PAIR33='.json_encode(batchCases(),JSON_THROW_ON_ERROR));
        putenv('BATCH_IDS='.json_encode(batchIds(),JSON_THROW_ON_ERROR));
    }
    $db->prepare("UPDATE projects SET hostname=? WHERE id=? AND tenant_id=?")->execute(["example.org",$f->projects[0],$f->tenant]);
    $url="https://example.org/page";
    $db->prepare("INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)")->execute([$f->tenant,$f->projects[0],$url,hash("sha256",$url,true)]);
    ob_start();
    session_start(Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    putenv('SID='.session_id());
    session_write_close();
    putenv('PROJECT='.$f->projects[0]);
    passthru('node tests/integration/pair33.cjs',$exit);
    if($exit!==0)throw new RuntimeException('browser checks');
}finally{
    if(session_id()!==''){session_start(Security::sessionOptions(false));$_SESSION=[];session_destroy();}
    $db->prepare("DELETE FROM service_runs WHERE tenant_id=?")->execute([$f->tenant]);
    $db->prepare("DELETE FROM project_urls WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
