<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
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
    require_once __DIR__.'/../../src/Seo/TrustedVisibleText.php';
    $db=$f->db;
    $p=$f->projects[0];
    $uk='Щоб дізнатися більше про співпрацю, зв’яжіться з відділом підтримки клієнтів нашої компанії.';
    $ru='Чтобы получить подробные условия сотрудничества, свяжитесь с отделом поддержки клиентов нашей компании.';
    $urls=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
    $check=$db->prepare('INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,http_status,issues,passed,report_json) VALUES(?,?,?,?,200,0,1,?)');
    $snap=$db->prepare('INSERT INTO seo_page_text_snapshots(tenant_id,project_id,url_id,visible_text) VALUES(?,?,?,?)');
    foreach(['/contacts/'=>$uk,'/ru/contacts/'=>$uk,'/ru/news/'=>$ru,'/ru/empty/'=>'Контакти'] as $path=>$text){
        $url='https://large.example'.$path;
        $urls->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
        $id=(int)$db->lastInsertId();
        if($path==='/ru/contacts/')$target=$id;
        $check->execute([$f->tenant,$p,$id,$f->user,json_encode(['url'=>$url,'source'=>'LIVE_HTML','passed'=>1,'issues'=>0,'checks'=>[['id'=>'html_lang']]],JSON_THROW_ON_ERROR)]);
        $snap->execute([$f->tenant,$p,$id,AIVisiory\Seo\TrustedVisibleText::extract('<main>'.$text.'</main>')]);
    }
    echo json_encode([$sessions,$p,$target],JSON_THROW_ON_ERROR),"\n";
    while($cmd=fgets(STDIN)){
        if(trim($cmd)==='partial'){$db->prepare('UPDATE seo_page_text_snapshots SET visible_text=? WHERE url_id=?')->execute([$uk.' Інша назва сторінки.',$target]);echo "ok\n";continue;}
        if(trim($cmd)==='stale')$db->prepare("UPDATE seo_page_text_snapshots SET captured_at='2001-01-01' WHERE url_id=?")->execute([$target]);
        elseif(trim($cmd)==='fixed')$db->prepare('UPDATE seo_page_text_snapshots SET captured_at=NOW(),visible_text=? WHERE url_id=?')->execute([$ru,$target]);
        else throw new RuntimeException('Invalid command');
        echo "ok\n";
    }
}finally{
    foreach(['seo_page_text_snapshots','seo_page_checks','project_urls'] as $table)
        $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
