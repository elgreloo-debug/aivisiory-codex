<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
$f=new LargeDatasetFixture();
try{
    session_start(Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'credentials_version'=>1,
        'authenticated_at'=>time(),'last_seen_at'=>time(),'csrf'=>bin2hex(random_bytes(32))];
    $sid=session_id();
    session_write_close();
    echo json_encode([$sid,$f->projects[0]],JSON_THROW_ON_ERROR),"\n";
    $q=$f->db->prepare("SELECT COUNT(DISTINCT d.id),COUNT(r.row_no),
        COALESCE(SUM(r.row_json->>'$.clicks'),0),COALESCE(SUM(r.row_json->>'$.impressions'),0)
        FROM large_datasets d LEFT JOIN large_dataset_rows r ON d.id=r.dataset_id
        WHERE d.project_id=? AND d.tenant_id=?");
    while(trim((string)fgets(STDIN))==='count'){
        $q->execute([$f->projects[0],$f->tenant]);
        echo json_encode(array_map('intval',$q->fetch(PDO::FETCH_NUM)),JSON_THROW_ON_ERROR),"\n";
    }
}finally{$f->cleanup();}
