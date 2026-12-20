<?php
declare(strict_types=1);

use AIVisiory\Auth\Auth;
use AIVisiory\DataLifecycle\{AccountErasure,RetentionInventory,View};
use AIVisiory\Dashboard\ProjectRepository;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/AccountErasure.php';
require_once __DIR__.'/../../src/DataLifecycle/RetentionInventory.php';
require_once __DIR__.'/../../src/DataLifecycle/View.php';
require_once __DIR__.'/../../src/Dashboard/ProjectRepository.php';
if (getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
$f=new LargeDatasetFixture();
$db=$f->db;
$user=$f->other;
$table='test_unclassified_'.bin2hex(random_bytes(6));
$created=false;
$ticket=null;
function accountCheck(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
}
try {
    $password=bin2hex(random_bytes(18));
    $db->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([Auth::passwordHash($password),$user]);
    $db->prepare("INSERT INTO support_tickets(tenant_id,user_id,subject) VALUES(?,?,'test retained')")->execute([$f->tenant,$user]);
    $ticket=(int)$db->lastInsertId();
    $db->prepare("INSERT INTO support_ticket_messages(ticket_id,tenant_id,customer_user_id,author_type,body)
        VALUES (?,?,?,'customer','visible only to support')")->execute([$ticket,$f->tenant,$user]);
    $db->prepare("INSERT INTO growth_actions(tenant_id,project_id,action_key,url,kind,baseline_json,created_by,updated_by)
        VALUES (?,?,?,'https://large.example/a','CTR_REVIEW','{}',?,?)")
        ->execute([$f->tenant,$f->projects[0],bin2hex(random_bytes(10)),$user,$user]);
    $plan=AccountErasure::preview($db,$user);
    accountCheck(!$plan['blocked']&&$plan['delete_counts']['project_memberships']===2,'membership preview');
    $close=static fn(array $p)=>AccountErasure::close($db,$user,$p['confirmation_email'],$password,$p['sha256'],bin2hex(random_bytes(16)));
    $db->exec("CREATE TABLE $table (owner_ref BIGINT UNSIGNED, sender_user_id BIGINT UNSIGNED, created_by BIGINT UNSIGNED, reviewer_id BIGINT UNSIGNED,
        assigned_to BIGINT UNSIGNED, FOREIGN KEY (assigned_to) REFERENCES platform_administrators(id),
        FOREIGN KEY (owner_ref) REFERENCES users(id)) ENGINE=InnoDB");
    $created=true;
    $db->prepare("INSERT INTO $table VALUES (?,?,?,?,NULL)")->execute([$user,$user,$user,$user]);
    // Unconstrained customer identifiers may be the only change after a migration.
    $db->exec("ALTER TABLE $table ADD recipient_id BIGINT, ADD parent_owner_ref BIGINT,
        ADD customer_uuid CHAR(36), ADD prior_uid BIGINT, ADD accepted_by_id BIGINT,
        ADD editor_key VARBINARY(32), ADD external_account_id BIGINT, ADD assigned_to_id BIGINT,
        ADD status_code INT");
    $unknown=AccountErasure::preview($db,$user);
    accountCheck($unknown['blocked']===['SCHEMA_NOT_REVIEWED'],'new table blocks closure');
    $inventory=RetentionInventory::inspect($db);
    accountCheck($inventory['unreviewed_account_fields']===array_map(
        fn($field)=>"$table.$field",['accepted_by_id','assigned_to_id','created_by','customer_uuid','editor_key',
            'external_account_id','owner_ref','parent_owner_ref','prior_uid','recipient_id','reviewer_id','sender_user_id']),'foreign key review');
    foreach (['ru','uk','en'] as $lang) {
        $html=View::render('account',$lang,$unknown,'test');
        accountCheck(!str_contains($html,'<form')&&!str_contains($html,$table),'no hidden schema or confirmation');
        $preview=$plan;
        $preview['delete_counts']['account_mail_outbox']=7;
        $preview['delete_counts']['account_tokens']=3;
        accountCheck(str_contains(View::render('account',$lang,$preview,'test'),'<dd>10</dd>'),'auth records visible');
    }
    foreach ([[$plan,'DELETION_PLAN_CHANGED'],[$unknown,'DELETION_BLOCKED']] as [$input,$reason]) {
        try { $close($input); throw new RuntimeException('unreviewed closure'); }
        catch (DomainException $e) { accountCheck($e->getMessage()===$reason,'wrong refusal'); }
    }
    accountCheck((int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn()===1,'record changed');
    $db->exec("DROP TABLE $table");
    $created=false;
    $db->exec("CREATE TABLE $table (recipient_id BIGINT) ENGINE=InnoDB");
    $created=true;
    $db->prepare("INSERT INTO $table VALUES (?)")->execute([$user]);
    $implicit=AccountErasure::preview($db,$user);
    accountCheck($implicit['blocked']===['SCHEMA_NOT_REVIEWED'],'unconstrained recipient alone must block');
    try { $close($plan); throw new RuntimeException('old plan bypassed new recipient'); }
    catch (DomainException $e) { accountCheck($e->getMessage()==='DELETION_PLAN_CHANGED','implicit plan changed'); }
    $db->exec("DROP TABLE $table");
    $created=false;
    $closed=$close(AccountErasure::preview($db,$user));
    accountCheck($closed['closed']&&in_array('SUPPORT_RECORDS',$closed['retained_categories'],true),'support retention');
    accountCheck((int)$db->query("SELECT COUNT(*) FROM support_ticket_messages WHERE ticket_id=$ticket")->fetchColumn()===1,'retained message');
    foreach ($f->projects as $project) {
        accountCheck(!ProjectRepository::activeProject($db,$f->tenant,$user,$project),'access revoked');
        accountCheck((bool)ProjectRepository::activeProject($db,$f->tenant,$f->user,$project),'other membership preserved');
    }
    $q=$db->prepare('SELECT COUNT(*) FROM growth_actions WHERE tenant_id=? AND created_by=? AND updated_by=?');
    $q->execute([$f->tenant,$user,$user]);
    accountCheck((int)$q->fetchColumn()===1,'shared recommendation retained');
    echo "PASS account scope, twelve unknown references, stale plan, retained support, two projects and three locales\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    if ($created) $db->exec("DROP TABLE $table");
    if ($ticket) {
        $db->prepare('DELETE FROM support_ticket_messages WHERE ticket_id=?')->execute([$ticket]);
        $db->prepare('DELETE FROM support_tickets WHERE id=?')->execute([$ticket]);
    }
    $db->prepare("DELETE FROM data_deletion_events WHERE scope='ACCOUNT' AND subject_id=?")->execute([$user]);
    $db->prepare('DELETE FROM growth_actions WHERE tenant_id=?')->execute([$f->tenant]);
    $f->cleanup();
}
