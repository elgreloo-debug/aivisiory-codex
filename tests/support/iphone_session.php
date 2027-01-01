<?php
declare(strict_types=1);
// Temporary account in a disposable loopback database. No HTTP endpoint or login bypass.
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||!preg_match('/^mysql:host=127\.0\.0\.1;port=3306;dbname=aivisiory_integration_test;charset=utf8mb4$/D',(string)getenv('AIVISIORY_DSN')))exit(77);
require_once __DIR__.'/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Auth.php';
// Node passes a socket as stdin. PHP's 60 s read timeout must not tear down the
// test account between commands during slow WebKit runs. EOF still ends it.
if ((stream_get_meta_data(STDIN)['stream_type']??'')==='tcp_socket'
    && !stream_set_timeout(STDIN,600)) throw new RuntimeException('FIXTURE_READ_TIMEOUT');
$f=new LargeDatasetFixture();
try{
    if(getenv("JOB_FIXTURE")==="1"){
        require_once __DIR__."/JobHistoryFixture.php";
        JobHistoryFixture::seed($f);
    }
    if(getenv("ARCHIVE_FIXTURE")==="1"){
        require_once __DIR__."/NetworkArchiveFixture.php";
        NetworkArchiveFixture::seed($f);
    }
    $password=bin2hex(random_bytes(16));
    $f->db->prepare('UPDATE users SET password_hash=?,email_verified_at=UTC_TIMESTAMP() WHERE id=?')
        ->execute([AIVisiory\Auth\Auth::passwordHash($password),$f->user]);
    $email=$f->db->prepare('SELECT email FROM users WHERE id=?');
    $email->execute([$f->user]);
    $path='/aivisiory/analysis-workspace?project_id='.$f->projects[0].'&lang=ru';
    echo json_encode(['email'=>$email->fetchColumn(),'password'=>$password,'tenant'=>$f->tenant,'path'=>$path],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    $counts=$f->db->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=? AND project_id=?');
    while(($line=fgets(STDIN))!==false && trim($line)!=='stop'){
        if(getenv('REAUTH_TEST')==='YES'){
            if(in_array(trim($line),['reader','owner'],true)){
                $change=$f->db->prepare('UPDATE tenant_memberships SET role=? WHERE tenant_id=? AND user_id=?');
                $change->execute([trim($line),$f->tenant,$f->user]);
                echo $change->rowCount()."\n";continue;
            }
            if(trim($line)==='removeProject'){
                $remove=$f->db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND user_id=? AND revoked_at IS NULL');
                $remove->execute([$f->tenant,$f->projects[0],$f->user]);
                echo $remove->rowCount()."\n";continue;
            }
            if(trim($line)==='addressFixtures'){
                $ids=[];
                foreach(['http://large.example/offer?tag=a&tag=b','https://large.example/new'] as $url){
                    $f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
                        ->execute([$f->tenant,$f->projects[0],$url,hash('sha256',$url,true)]);
                    $ids[]=(int)$f->db->lastInsertId();
                }
                echo json_encode($ids)."\n";continue;
            }
            if(trim($line)==='invalidate'){
                $f->db->prepare('UPDATE users SET credentials_version=credentials_version+1 WHERE id=?')->execute([$f->user]);
                echo "invalidated\n";continue;
            }
            if(trim($line)==='revoke'){
                $f->db->prepare('UPDATE users SET credentials_version=credentials_version+1 WHERE id=?')->execute([$f->other]);
                $revoke=$f->db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=? AND project_id=? AND user_id=? AND revoked_at IS NULL');
                $revoke->execute([$f->tenant,$f->projects[0],$f->other]);
                echo $revoke->rowCount()."\n";continue;
            }
            if(trim($line)==='second'){
                $other=bin2hex(random_bytes(16));
                $f->db->prepare('UPDATE users SET password_hash=?,email_verified_at=UTC_TIMESTAMP() WHERE id=?')
                    ->execute([AIVisiory\Auth\Auth::passwordHash($other),$f->other]);
                $email->execute([$f->other]);
                echo json_encode(['email'=>$email->fetchColumn(),'password'=>$other,'tenant'=>$f->tenant])."\n";continue;
            }
        }
        $counts->execute([$f->tenant,$f->projects[0]]);
        echo $counts->fetchColumn()."\n";
    }
}finally{
    if(getenv("JOB_FIXTURE")==="1")JobHistoryFixture::cleanup($f);
    if(getenv("ARCHIVE_FIXTURE")==="1")NetworkArchiveFixture::cleanup($f);
    $f->db->prepare('DELETE FROM service_runs WHERE tenant_id=?')->execute([$f->tenant]);
    if(isset($ids)){
        $f->db->prepare('DELETE FROM page_keywords WHERE tenant_id=?')->execute([$f->tenant]);
        $f->db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute([$f->tenant]);
    }
    $f->cleanup();
}
