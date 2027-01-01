<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
use AIVisiory\Google\SearchExportHistory;
use AIVisiory\ServiceWorkbench\Store;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Google/SearchExportHistory.php';

function assertSearchHistory(bool $value):void {
    if (!$value) throw new RuntimeException('Unexpected Search Console history');
}
$f=new LargeDatasetFixture();
$db=$f->db;
$project=$f->projects[0];
try {
    $input=[
        'start'=>'2026-12-01','end'=>'2026-12-14',
        'queries'=>['tea'=>['clicks'=>1,'impressions'=>120,'position'=>5]],
        'windows'=>[['end'=>'2026-12-07','clicks'=>70],['end'=>'2026-12-14','clicks'=>35]]
    ];
    for ($day=1;$day<=14;$day++) $input['days'][sprintf('2026-12-%02d',$day)]=['clicks'=>$day<=7?10:5];
    $count=static function() use ($db,$project):int {
        $q=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');
        $q->execute([$project]);
        return (int)$q->fetchColumn();
    };
    $save=static fn($input,$key,$host='large.example')=>SearchExportHistory::save(
        $db,$f->tenant,$f->user,$project,$host,'ru',$input,$key
    );
    $key=bin2hex(random_bytes(16));
    $bad=$input;
    $bad['windows'][1]['end']='invalid';
    try {
        $save($bad,$key);
        throw new LogicException('Accepted a malformed final service');
    } catch (InvalidArgumentException) {}
    assertSearchHistory(!$db->inTransaction() && $count()===0);
    $first=$save($input,$key);
    $again=$save($input,$key);
    assertSearchHistory($count()===4 && count(array_filter(array_column($again,'replayed')))===4);
    assertSearchHistory(array_column($first,'id')===array_column($again,'id'));
    foreach ($first as $row) {
        $record=Store::get($db,$f->tenant,$f->user,$project,$row['id']);
        assertSearchHistory($record['source']==='USER_IMPORTED' && $record['url_id']===null
            && $record['result']['billing_status']==='NOT_BILLABLE');
    }
    $save($input,bin2hex(random_bytes(16)));
    assertSearchHistory($count()===8);
    foreach (['second.example','large.example'] as $host) {
        if ($host==='large.example') {
            $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')
               ->execute([$project,$f->user]);
        }
        try {
            $save($input,$key,$host);
            throw new LogicException('Allowed mismatched or revoked replay');
        } catch (RuntimeException $error) {
            assertSearchHistory($error->getMessage()==='FORBIDDEN');
        }
        assertSearchHistory(!$db->inTransaction() && $count()===8);
    }
    echo "PASS Search Console transaction, rollback, duplicate, new run, origin, access and billing\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    $db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$project]);
    $f->cleanup();
}
