<?php
declare(strict_types=1);
use AIVisiory\Auth\Auth;
use AIVisiory\DataLifecycle\AccountErasure;
use AIVisiory\Infrastructure\Db;
use AIVisiory\Security\Security;
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/DataLifecycle/AccountErasure.php';
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;')) exit(77);

// Share the ephemeral session directory of the export_scope fixture only.
[$sid,$report]=json_decode(fgets(STDIN),true,8,JSON_THROW_ON_ERROR);
session_id($sid);
session_start(Security::sessionOptions(false));
$user=$_SESSION['user_id'];
$tenant=$_SESSION['tenant_id'];
session_write_close();
$db=Db::connect();
$args=[$tenant,$user,$report];
$where=' WHERE tenant_id=? AND user_id=? AND id=?';
$marker=bin2hex(random_bytes(20));
$q=$db->prepare("UPDATE network_analysis_runs SET report_json=JSON_SET(report_json,'$.diagnostics.private_note',?)".$where);
$q->execute([$marker,...$args]);
if ($q->rowCount()!==1) throw new RuntimeException('Missing controlled network capture');
echo $marker,"\n";
if (trim((string)fgets(STDIN))!=='close') exit(1);
$password=bin2hex(random_bytes(24));
$db->prepare("UPDATE users SET password_hash=? WHERE id=? AND email LIKE 'large-%@example.invalid'")
   ->execute([Auth::passwordHash($password),$user]);
$plan=AccountErasure::preview($db,$user);
if ($plan['blocked']) throw new RuntimeException('Blocked test closure');
$result=AccountErasure::close($db,$user,$plan['confirmation_email'],$password,$plan['sha256'],bin2hex(random_bytes(16)));
try {
    if (!$result['closed']) throw new RuntimeException('Closure failed');
    echo "closed\n";
    if (trim((string)fgets(STDIN))!=='verify') throw new RuntimeException('Missing HTTP checks');
    $q=$db->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(report_json,'$.diagnostics.private_note')) FROM network_analysis_runs".$where);
    $q->execute($args);
    if ($q->fetchColumn()!==$marker) throw new RuntimeException('Unexpected removal of retained report');
    foreach (['service_runs','page_set_reports','local_page_reports'] as $table) {
        $q=$db->prepare("SELECT COUNT(*) FROM $table WHERE tenant_id=? AND user_id=?");
        $q->execute([$tenant,$user]);
        if ((int)$q->fetchColumn()!==1) throw new RuntimeException('Retained report missing');
    }
} finally {
    $db->prepare("DELETE FROM data_deletion_events WHERE scope='ACCOUNT' AND subject_id=? AND id=?")
        ->execute([$user,$result['audit_event_id']]);
}
