<?php
declare(strict_types=1);
use AIVisiory\Auth\Auth;
use AIVisiory\DataLifecycle\{AccountErasure,AccountScope};
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/AccountErasure.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
$f=new LargeDatasetFixture();
$db=$f->db;
$user=$f->other;
$admin=0;
function personalCheck(bool $ok,string $message):void {
    if (!$ok) throw new RuntimeException($message);
}
function personalRows(PDO $db,int $user):array {
    $rows=[];
    foreach(AccountScope::ERASE as $table) {
        $q=$db->prepare("SELECT * FROM $table WHERE user_id=?");
        $q->execute([$user]);
        $rows[$table]=$q->fetchAll(PDO::FETCH_ASSOC);
        sort($rows[$table]);
    }
    return $rows;
}
try {
    $password=bin2hex(random_bytes(18));
    $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([Auth::passwordHash($password),$user]);
    $urls=[];
    foreach ($f->projects as $i=>$project) {
        $url='https://'.['large.example','second.example'][$i].'/';
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
           ->execute([$f->tenant,$project,$url,hash('sha256',$url,true)]);
        $urls[$project]=(int)$db->lastInsertId();
    }
    foreach([$f->user,$user] as $id) {
        $db->prepare("INSERT INTO user_preferences(user_id,first_name,last_name) VALUES(?,'Alice','Example')")->execute([$id]);
        $db->prepare("INSERT INTO account_tokens(user_id,purpose,token_hash,expires_at) VALUES(?,'reset',?,UTC_TIMESTAMP()+INTERVAL 1 DAY)")
            ->execute([$id,random_bytes(32)]);
        $db->prepare('INSERT INTO account_mail_outbox(user_id,payload_ciphertext) VALUES(?,?)')->execute([$id,random_bytes(64)]);
        $db->prepare('INSERT INTO google_login_identities(google_sub,user_id) VALUES(?,?)')->execute([bin2hex(random_bytes(20)),$id]);
        foreach ($f->projects as $i=>$project) {
            $host=['large.example','second.example'][$i];
            $db->prepare("INSERT INTO client_pagespeed_keys(tenant_id,project_id,user_id,sealed_key) VALUES(?,?,?,?)")
                ->execute([$f->tenant,$project,$id,random_bytes(32)]);
            $db->prepare("INSERT INTO page_keywords(tenant_id,project_id,user_id,url_id,revision,keywords_json) VALUES(?,?,?,?,1,JSON_ARRAY('tea'))")
                ->execute([$f->tenant,$project,$id,$urls[$project]]);
            $db->prepare("INSERT INTO project_report_choices(tenant_id,project_id,user_id,source,resource_key) VALUES(?,?,?,'gsc',?)")
                ->execute([$f->tenant,$project,$id,'sc-domain:'.$host]);
            $db->prepare("INSERT INTO research_history(request_hash,tenant_id,user_id,project_id,hostname,kind,payload) VALUES(?,?,?,?,?,1,JSON_OBJECT())")->execute([random_bytes(32),$f->tenant,$id,$project,$host]);
            $db->prepare('INSERT INTO google_serp_snapshots(request_hash,tenant_id,user_id,project_id,hostname) VALUES(?,?,?,?,?)')
                ->execute([random_bytes(32),$f->tenant,$id,$project,$host]);
            $db->prepare("INSERT INTO user_notifications(tenant_id,user_id,event_key,event_type,resource_id) VALUES(?,?,?,'report_ready',?)")
                ->execute([$f->tenant,$id,'report-'.$project,$project]);
        }
    }
    $before=personalRows($db,$user);
    $neighbor=personalRows($db,$f->user);
    $plan=AccountErasure::preview($db,$user);
    foreach (['local_page_reports','network_analysis_runs','page_set_reports','project_comparison_reports','service_runs'] as $table) {
        personalCheck(AccountScope::disposition($table)==='PRIVATE_PROJECT_REPORTS','incorrect classification '.$table);
    }
    personalCheck(in_array('PRIVATE_PROJECT_REPORTS',$plan['retained_categories'],true),'missing retained reports');
    personalCheck(!$plan['blocked'],'unexpected refusal '.implode(',',array_merge($plan['blocked'],$plan['unreviewed_account_fields'])));
    foreach ($before as $table=>$rows) {
        personalCheck(count($rows)>0&&$plan['delete_counts'][$table]===count($rows),'missing preview '.$table);
    }
    $close=fn()=>AccountErasure::close($db,$user,$plan['confirmation_email'],$password,$plan['sha256'],bin2hex(random_bytes(16)));
    $db->prepare("INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,'unused','unused','operator')")
        ->execute([bin2hex(random_bytes(10)).'@example.invalid']);
    $admin=(int)$db->lastInsertId();
    $db->prepare("INSERT INTO data_legal_holds(scope,subject_id,tenant_id,reason_code,created_by_admin_id,created_at)
        VALUES('PROJECT',?,?,'LEGAL_REQUEST',?,UTC_TIMESTAMP())")->execute([$f->projects[1],$f->tenant,$admin]);
    $hold=(int)$db->lastInsertId();
    personalCheck(in_array('LEGAL_HOLD',AccountErasure::preview($db,$user)['blocked'],true),'missing hold');
    try { $close(); throw new RuntimeException('pre-hold confirmation accepted'); }
    catch (DomainException $e) { personalCheck($e->getMessage()==='DELETION_PLAN_CHANGED','unexpected refusal reason'); }
    personalCheck(personalRows($db,$user)===$before,'partial deletion during hold');
    $db->prepare('UPDATE data_legal_holds SET released_at=UTC_TIMESTAMP(),released_by_admin_id=? WHERE id=?')->execute([$admin,$hold]);
    $result=$close();
    personalCheck($result['closed'] && !$result['remote_token_revocation_performed'],'closure status');
    foreach (personalRows($db,$user) as $table=>$rows) {
        personalCheck(!$rows&&$result['deleted_counts'][$table]===count($before[$table]),'deletion mismatch '.$table);
    }
    personalCheck(personalRows($db,$f->user)===$neighbor,'other account changed');
    echo "PASS all ten personal tables, two accounts and two projects, intervening hold and neighbor isolation\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    foreach (AccountScope::ERASE as $table)
        $db->prepare("DELETE FROM $table WHERE user_id IN (?,?)")->execute([$user,$f->user]);
    $db->prepare("DELETE FROM data_deletion_events WHERE scope='ACCOUNT' AND subject_id=?")->execute([$user]);
    $db->prepare('DELETE FROM project_urls WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
    if ($admin) $db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$admin]);
}
