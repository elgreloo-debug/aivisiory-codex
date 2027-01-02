<?php
declare(strict_types=1);
use AIVisiory\Security\Security;
use AIVisiory\LocalAnalysis\LocalReportStore;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/LocalAnalysis/LocalReportStore.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
$f=new LargeDatasetFixture();
try {
    // The real project search dialog is enabled at 20 accessible projects.
    if (getenv('AV_TEST_DIRECTORY')==='YES') {
        for ($n=1;$n<=20;$n++) {
            $f->db->prepare('INSERT INTO projects(tenant_id,hostname) VALUES(?,?)')
                ->execute([$f->tenant,'site-'.$n.'.example']);
            $id=(int)$f->db->lastInsertId();
            $f->projects[]=$id;
            $f->db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)')
                ->execute([$f->tenant,$id,$f->user]);
        }
    }
    $sessions=[];
    foreach ([$f->user,$f->other] as $user) {
        session_id('');
        session_start(Security::sessionOptions(false));
        $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$user,'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32)),
            'authenticated_at'=>time(),'last_seen_at'=>time()];
        $sessions[]=session_id();
        session_write_close();
    }
    $p=$f->projects[0];
    $url='https://large.example/review';
    $f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
    $id=(int)$f->db->lastInsertId();
    $initialUrlId=$id;
    $html='<html><body><main>This sample is used for the private customer workspace URL checks.</main></body></html>';
    // Optional populated gallery. This fixture is CLI-only on a disposable database.
    $gallery=getenv('AIV_GALLERY')==='1';
    if($gallery){
        $f->db->prepare('INSERT INTO user_preferences(user_id,locale,first_name,last_name) VALUES(?,?,?,?)')
            ->execute([$f->user,'ru','Анна','Соколова']);
        if(getenv('AIV_SHOWCASE')!=='1'){
            $f->db->prepare('INSERT INTO wallet_accounts(user_id,available_cents,reserved_cents) VALUES(?,2740,300)')->execute([$f->user]);
        }
        $f->db->prepare("INSERT INTO support_tickets(tenant_id,user_id,subject,status) VALUES(?,?,?,'open')")
            ->execute([$f->tenant,$f->user,'Как сравнить позиции до и после изменения заголовка?']);
        $ticket=(int)$f->db->lastInsertId();
        $f->db->prepare("INSERT INTO support_ticket_messages(ticket_id,tenant_id,customer_user_id,author_type,body) VALUES(?,?,?,'customer',?)")
            ->execute([$ticket,$f->tenant,$f->user,'Хочу сравнить клики по странице каталога за два периода.']);

        $html='<html lang="ru"><head><title>Выбираем кофейную воронку для дома — Север</title><meta name="viewport" content="width=device-width, initial-scale=1"></head><body><main><h1>Как выбрать воронку для кофе</h1><p>Для одной чашки используйте 15 г кофе и 250 мл воды. Керамика медленнее прогревается, пластик лучше подходит для поездок.</p><img src="/pour-over.jpg"><a href="/catalog">Каталог воронок</a></main></body></html>';
    }
    $report=LocalReportStore::save($f->db,$f->tenant,$f->user,$p,$id,$html,bin2hex(random_bytes(16)));
    // A populated dashboard exercises real tenant-scoped pagination and charts.
    $insert=$f->db->prepare("INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,checked_at,http_status,issues,passed,report_json) VALUES(?,?,?,?,?,200,?,?,?)");
    foreach ([4,5,6,6,8,7,9,10,10,11,12] as $i=>$passes) {
        if($gallery && $i%3===0){
            $url='https://large.example/'.['catalog','guides/grind','delivery','coffee/ethiopia'][intdiv($i,3)];
            $f->db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
                ->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
            $id=(int)$f->db->lastInsertId();
        }
        if($gallery){
            require_once __DIR__.'/../../src/Seo/PageAnalyzer.php';
            require_once __DIR__.'/../../src/Seo/PageCheckHistory.php';
            $page=str_replace('Выбираем кофейную воронку для дома', ['Каталог кофе','Как выбрать помол','Доставка кофе','Кофе из Эфиопии'][intdiv($i,3)],$html);
            if($i<4)$page=str_replace(' lang="ru"','',$page);
            if($i>=5)$page=str_replace('<img ', '<img alt="Кофе" ',$page);
            if($i>=8)$page=str_replace('</head>','<link rel="canonical" href="'.$url.'"></head>',$page);
            $snapshot=AIVisiory\Seo\PageAnalyzer::analyze($page,$url,$i===0?404:200);
            $check=AIVisiory\Seo\PageCheckHistory::save($f->db,$f->tenant,$p,$id,$f->user,$snapshot);
            $f->db->prepare('UPDATE seo_page_checks SET checked_at=? WHERE tenant_id=? AND id=?')
                ->execute([sprintf('2026-11-%02d 12:00:00',$i+1),$f->tenant,$check]);
            continue;
        }
        $issues=max(1,6-intdiv($i,2));
        $checks=[];
        for($j=0;$j<$passes+$issues;$j++)$checks[]=['id'=>'sample_'.$j,'status'=>$j<$issues?'ISSUE':'PASS'];
        $payload=json_encode(['source'=>'LIVE_HTML','url'=>$url,'checks'=>$checks,'passed'=>$passes,'issues'=>$issues,'http_status'=>200],JSON_THROW_ON_ERROR);
        $insert->execute([$f->tenant,$p,$id,$f->user,sprintf('2026-11-%02d 12:00:00',$i+1),$issues,$passes,$payload]);
    }
    $response=[$sessions,$p,$report['report_id'],$initialUrlId];
    if($gallery&&getenv('AIV_SHOWCASE')==='1'){
        require_once __DIR__.'/../support/CabinetShowcase.php';
        $showcase=new CabinetShowcase($f);
        $showcase->seed();
        $response[]=$showcase->versions;
    }
    echo json_encode($response,JSON_THROW_ON_ERROR),"\n";
    fgets(STDIN);
} finally {
    if(isset($showcase))$showcase->cleanup();
    foreach (['support_ticket_messages','support_tickets','user_notifications','page_keywords','page_set_reports','local_page_reports','seo_page_checks','service_runs','project_urls'] as $table)
        $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
    if($gallery??false){
        $f->db->prepare('DELETE FROM user_preferences WHERE user_id=?')->execute([$f->user]);
        if(getenv('AIV_SHOWCASE')!=='1')$f->db->prepare('DELETE FROM wallet_accounts WHERE user_id=?')->execute([$f->user]);
    }
    $f->cleanup();
}
