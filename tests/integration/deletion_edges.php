<?php
declare(strict_types=1);
use AIVisiory\DataLifecycle\{AccountErasure,ProjectErasure,RetentionInventory};
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/DataLifecycle/AccountErasure.php';
require_once __DIR__.'/../../src/DataLifecycle/ProjectErasure.php';
require_once __DIR__.'/../../src/DataLifecycle/RetentionInventory.php';
if (getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
$f=new LargeDatasetFixture();
$db=$f->db;
$project=$f->projects[0];
$hash=random_bytes(32);
$created=[];
function edgeCheck(bool $ok):void {
    if (!$ok) throw new RuntimeException('unexpected indirect deletion policy');
}
try {
    $db->prepare("INSERT INTO google_serp_snapshots(request_hash,tenant_id,user_id,project_id,hostname)
        VALUES(?,?,?,?,'large.example')")->execute([$hash,$f->tenant,$f->other,$project]);
    $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$project]);
    $plan=static fn()=>ProjectErasure::preview($db,$f->tenant,$f->user,$project);
    $account=static fn()=>AccountErasure::preview($db,$f->other);
    $prior=$plan();
    $db->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([\AIVisiory\Auth\Auth::passwordHash(bin2hex(random_bytes(18))),$f->other]);
    edgeCheck(!$prior['blocked']&&!$account()['blocked']);
    edgeCheck($db->query('SELECT DATABASE()')->fetchColumn()==='aivisiory_integration_test');
    $probe='extra_'.bin2hex(random_bytes(8));
    foreach (['projects','service_import_chunks','large_dataset_rows','seo_page_link_snapshots','google_serp_snapshots'] as $table) {
        $db->exec("ALTER TABLE `$table` ADD COLUMN `$probe` BIGINT NULL");
        try {
            $changed=$plan();
            $scope=RetentionInventory::inspect($db);
            edgeCheck($changed['blocked']===['SCHEMA_NOT_REVIEWED']);
            edgeCheck($scope['unreviewed_project_fields']===[$table.'.'.$probe]);
            edgeCheck($account()['blocked']===($table==='google_serp_snapshots'?['SCHEMA_NOT_REVIEWED']:[]));
            foreach ([[$prior,'DELETION_PLAN_CHANGED'],[$changed,'DELETION_BLOCKED']] as [$input,$reason]) {
                try {
                    ProjectErasure::purge($db,$f->tenant,$f->user,$project,'large.example',$input['sha256'],bin2hex(random_bytes(16)));
                    throw new LogicException('unreviewed project column');
                } catch (DomainException $e) { edgeCheck($e->getMessage()===$reason); }
            }
        } finally {
            $db->exec("ALTER TABLE `$table` DROP COLUMN `$probe`");
        }
        edgeCheck($plan()===$prior);
    }
    foreach (['CASCADE','SET NULL'] as $rule) {
        $table='test_child_'.bin2hex(random_bytes(6));
        $db->exec("CREATE TABLE $table (snapshot BINARY(32), FOREIGN KEY(snapshot)
            REFERENCES google_serp_snapshots(request_hash) ON DELETE $rule) ENGINE=InnoDB");
        $created[]=$table;
        $db->prepare("INSERT INTO $table VALUES (?)")->execute([$hash]);
    }
    $blocked=$plan();
    edgeCheck($blocked['blocked']===['SCHEMA_NOT_REVIEWED']&&$account()['blocked']===['SCHEMA_NOT_REVIEWED']);
    $review=RetentionInventory::inspect($db);
    edgeCheck(count($review['unreviewed_project_writes'])===2&&count($review['unreviewed_account_writes'])===2);
    foreach ([[$prior,'DELETION_PLAN_CHANGED'],[$blocked,'DELETION_BLOCKED']] as [$input,$reason]) {
        try {
            ProjectErasure::purge($db,$f->tenant,$f->user,$project,'large.example',$input['sha256'],bin2hex(random_bytes(16)));
            throw new LogicException('unsafe purge');
        } catch (DomainException $e) { edgeCheck($reason===$e->getMessage()); }
    }
    foreach ($created as $table) edgeCheck($db->query("SELECT snapshot FROM $table")->fetchColumn()===$hash);
    echo "PASS project, two import children, link snapshot, shared snapshot, indirect cascade and nullification, stale confirmation, both scopes, original data intact\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    foreach ($created as $table) $db->exec("DROP TABLE $table");
    $db->prepare('DELETE FROM google_serp_snapshots WHERE request_hash=?')->execute([$hash]);
    $f->cleanup();
}
