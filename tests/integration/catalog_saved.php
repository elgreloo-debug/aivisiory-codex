<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Text.php';
use AIVisiory\ServiceWorkbench\{Catalog,Store,Text};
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
    $db=$f->db;
    $p=$f->projects[0];
    $db->prepare('UPDATE projects SET hostname=? WHERE id=?')->execute(['example.org',$p]);
    $fixture=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true,512,JSON_THROW_ON_ERROR);
    $url=$fixture['url'];
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
    $urlId=(int)$db->lastInsertId();
    if(($argv[1]??'')==='switch'){
        $secondUrl='https://example.org/second-page';
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
            ->execute([$f->tenant,$p,$secondUrl,hash('sha256',$secondUrl,true)]);
    }
    $save=fn($key,$input)=>Store::save($db,$f->tenant,$f->user,$p,$key,$input,bin2hex(random_bytes(16)),'en',$urlId)['report_id'];
    $baseline=$save('page_seo',$fixture['inputs']['page_seo']);
    $empty=($argv[1]??'')==='empty';
    $reports=[];
    foreach(json_decode(file_get_contents(__DIR__.'/../../config/services.json'),true,512,JSON_THROW_ON_ERROR) as $service){
        $key=$service['id'];
        $data=$fixture['inputs'][$key];
        if(in_array($key,['reports','seo_copilot','fix_verification'],true))$data['report_id']=$baseline;
        $id=$save($key,$empty?[]:$data);
        $saved=Store::get($db,$f->tenant,$f->user,$p,$id);
        $state=$saved['result']['status'];
        $expected=$empty&&$key!=='history'?['NEEDS_DATA','NEEDS_CONNECTION']:['PARTIAL'];
        if(!in_array($state,$expected,true))throw new RuntimeException("Unexpected $key status $state");
        $reports[$key]=['id'=>$id];
        foreach(['en','ru','ua'] as $lang){
            $reports[$key][$lang]=Catalog::title($key,$lang);
            $reports[$key]['status'][$lang]=Text::state($state,Text::get($lang));
        }
    }
    if(($argv[1]??'')==='resume-extended'){
        require_once __DIR__.'/../../src/PageSet/PageSetStore.php';
        $t=$f->tenant;
        $u=$f->user;
        $html='<html><body><main>Sample article about city cycling with more than forty characters.</main></body></html>';
        $second='https://example.org/second';
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
            ->execute([$t,$p,$second,hash('sha256',$second,true)]);
        $pages=[['url_id'=>$urlId,'html'=>$html],['url_id'=>(int)$db->lastInsertId(),'html'=>$html]];
        $reports['set_report_id']=\AIVisiory\PageSet\PageSetStore::save($db,$t,$u,$p,$pages,bin2hex(random_bytes(16)))['report_id'];
        $reports['report_id']=\AIVisiory\LocalAnalysis\LocalReportStore::save($db,$t,$u,$p,$urlId,$html,bin2hex(random_bytes(16)))['report_id'];
        // Controlled historical capture, without remote transport.
        require_once __DIR__.'/../../src/NetworkAnalysis/CapturedPageReport.php';
        $capture=\AIVisiory\NetworkAnalysis\CapturedPageReport::build([
            'source'=>'CONTROLLED_HTTP_TEST','target_url'=>$url,
            'page'=>['state'=>'COMPLETE','hops'=>[['status'=>200,'url'=>$url]],
                'response'=>['url'=>$url,'status'=>200,'headers'=>['content-type'=>['text/html']],
                    'body'=>$html,'fetched_at'=>'2026-12-01T12:00:00Z']]],$p);
        $db->prepare("INSERT INTO network_analysis_runs
            (tenant_id,project_id,url_id,user_id,request_key,input_sha256,state,source,analyzer_version,issues,report_json)
            VALUES(?,?,?,?,?,?,'COMPLETE','CONTROLLED_HTTP_TEST','fixture',0,?)")
            ->execute([$t,$p,$urlId,$u,bin2hex(random_bytes(16)),random_bytes(32),json_encode($capture,JSON_THROW_ON_ERROR)]);
        $reports['network_report_id']=(int)$db->lastInsertId();
    }
    echo json_encode([$sessions,$p,$reports],JSON_THROW_ON_ERROR),"\n";
    $command=trim((string)fgets(STDIN));
    if($command==='expire' && in_array($argv[1]??'',['resume','resume-extended'],true)){
        require_once __DIR__.'/../../src/Auth.php';
        $credentials=[];
        foreach ([$f->user,$f->other] as $uid){
            $password=bin2hex(random_bytes(16));
            $db->prepare('UPDATE users SET credentials_version=credentials_version+1,password_hash=?,email_verified_at=UTC_TIMESTAMP() WHERE id=?')
                ->execute([AIVisiory\Auth\Auth::passwordHash($password),$uid]);
            $email=$db->prepare('SELECT email FROM users WHERE id=?');
            $email->execute([$uid]);
            $credentials[]=[$email->fetchColumn(),$password,$f->tenant];
        }
        echo json_encode($credentials,JSON_THROW_ON_ERROR),"\n";
        $command=trim((string)fgets(STDIN));
    }
    if($command==='control'){
        $other=$f->projects[1];
        $control=Store::save($db,$f->tenant,$f->user,$other,'history',[],bin2hex(random_bytes(16)),'en');
        echo json_encode([$other,$control['report_id']],JSON_THROW_ON_ERROR),"\n";
        if(trim((string)fgets(STDIN))!=='revoke')throw new RuntimeException('Missing revocation command');
        $query=$db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP()
            WHERE tenant_id=? AND user_id=? AND project_id=? AND revoked_at IS NULL');
        $query->execute([$f->tenant,$f->user,$p]);
        if($query->rowCount()!==1)throw new RuntimeException('Unexpected membership count');
        echo "revoked\n";
        fgets(STDIN);
    }
} finally {
    foreach(['service_alerts','service_monitor_rules','user_notifications','page_keywords','local_page_reports','network_analysis_runs','page_set_reports','service_runs','project_urls'] as $table)
        $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
