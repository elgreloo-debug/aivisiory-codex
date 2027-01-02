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
    fwrite(STDOUT,json_encode([$sessions,$p,$ids],JSON_THROW_ON_ERROR)."\n");
    while (($line=fgets(STDIN))!==false) {
        switch(trim($line)) {
            case 'expire':
            case 'renew':
                session_id($sessions[0]);
                if(!session_start(Security::sessionOptions(false))||session_id()!==$sessions[0])throw new RuntimeException("Session unavailable");
                $_SESSION['authenticated_at']=$_SESSION['last_seen_at']=(trim($line)==='renew'?time():time()-86400);
                session_write_close();
                break;
            case 'test-login':
                require_once __DIR__.'/../../src/Auth.php';
                $password=bin2hex(random_bytes(16));
                $f->db->prepare('UPDATE users SET password_hash=?,email_verified_at=UTC_TIMESTAMP() WHERE id=?')
                    ->execute([AIVisiory\Auth\Auth::passwordHash($password),$f->user]);
                $email=$f->db->prepare('SELECT email FROM users WHERE id=?');
                $email->execute([$f->user]);
                echo json_encode([$email->fetchColumn(),$password,$f->tenant],JSON_THROW_ON_ERROR),"\n";
                continue 2;
            case 'seed-reports':
                $add=$f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
                $check=$f->db->prepare('INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,checked_at,http_status,issues,passed,report_json) VALUES(?,?,?,?,?,200,?,?,?)');
                for($i=1;$i<=23;$i++){
                    $url=sprintf('https://large.example/parts/%02d/',$i);
                    $add->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
                    $issues=$i%5;
                    $report=['source'=>'LIVE_HTML','url'=>$url,'checks'=>array_fill(0,8,[]),'issues'=>$issues,'passed'=>8-$issues];
                    $check->execute([$f->tenant,$p,$f->db->lastInsertId(),$f->user,sprintf('2026-02-01 14:%02d:00',$i),
                        $issues,8-$issues,json_encode($report,JSON_THROW_ON_ERROR)]);
                }
                break;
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
        fwrite(STDOUT,"ok\n");
    }
} finally {
    foreach (['user_notifications','service_runs','seo_page_checks','project_urls'] as $table)
        $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
