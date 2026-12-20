<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Store;
use AIVisiory\Security\Security;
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
    $data=json_decode(file_get_contents(__DIR__.'/../fixtures/dataset_comparison_20261105/cases.json'),true,512,JSON_THROW_ON_ERROR);
    $p=$f->projects[0];
    $ids=[];
    $save=fn($service,$input)=>Store::save($f->db,$f->tenant,$f->user,$p,$service,$input,bin2hex(random_bytes(16)))['report_id'];
    foreach (['ga4','gsc'] as $service) {
        foreach (['baseline','current'] as $side) $ids[$service][]=$save($service,$data[$service][$side]);
    }
    echo json_encode([$sessions,$p,$ids],JSON_THROW_ON_ERROR),"\n";
    while (($line=fgets(STDIN))!==false) {
        switch(trim($line)) {
            case 'add':
                foreach (['ga4','gsc'] as $service) {
                    $next=$data[$service]['current'];
                    $next['_source_context']['timezone']='Asia/Tokyo';
                    $save($service,$next);
                }
                break;
            case 'revoke':
                $f->db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')
                    ->execute([$p,$f->user]);
                break;
            default: throw new RuntimeException('Invalid command');
        }
        echo "ok\n";
    }
} finally {
    foreach (['user_notifications','service_runs'] as $table)
        $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
