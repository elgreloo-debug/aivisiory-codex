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
    $db->prepare("UPDATE projects SET hostname=? WHERE id=? AND tenant_id=?")->execute(["example.org",$f->projects[0],$f->tenant]);
    $url="https://example.org/page";
    $db->prepare("INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)")->execute([$f->tenant,$f->projects[0],$url,hash("sha256",$url,true)]);
    require_once __DIR__."/../../src/ServiceWorkbench/Store.php";
    require_once __DIR__."/../support/ServiceCases32.php";
    $lang=getenv("LANG32");
    if(!in_array($lang,["en","ru","ua"],true))throw new RuntimeException("locale");
    $cases=cases32();
    $baseline=AIVisiory\ServiceWorkbench\Store::save($db,$f->tenant,$f->user,$f->projects[0],"page_seo",$cases["page_seo/base"],bin2hex(random_bytes(16)),$lang,(int)$db->lastInsertId());
    putenv("BASE32=".$baseline["report_id"]);
    putenv("INPUT32=".json_encode($cases,JSON_THROW_ON_ERROR));
    ob_start();
    session_start(Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    putenv('SID='.session_id());
    session_write_close();
    putenv('PROJECT='.$f->projects[0]);
    passthru('node tests/integration/journey32.cjs',$exit);
    if($exit!==0)throw new RuntimeException('browser checks');
}finally{
    if(session_id()!==''){session_start(Security::sessionOptions(false));$_SESSION=[];session_destroy();}
    foreach(["service_alerts","service_monitor_rules","service_runs"] as $table)
        $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
    $db->prepare("DELETE FROM project_urls WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
