<?php
declare(strict_types=1);

use AIVisiory\Dashboard\ProjectComparisonView;
use AIVisiory\Seo\ComparisonPagePicker;
use AIVisiory\Seo\ProjectLinkSnapshotRepository;

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||!preg_match('/^mysql:host=127\.0\.0\.1;port=\d+;dbname=aivisiory_integration_test;charset=utf8mb4$/D',(string)getenv('AIVISIORY_DSN')))exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Seo/ComparisonPagePicker.php';
require_once __DIR__.'/../../src/Seo/ProjectLinkSnapshotRepository.php';
require_once __DIR__.'/../../src/Dashboard/ProjectComparisonView.php';

$f=new LargeDatasetFixture();
$db=$f->db;
$t=$f->tenant;
$p=$f->projects[0];
$u=$f->user;
$url='https://large.example/legacy';
$report=['source'=>'LIVE_HTML','url'=>$url];
$legacy='["https://large.example/old"]';
try {
    if($db->query('SELECT MAX(filename) FROM schema_migrations')->fetchColumn()!=='077_page_keywords.sql')
        throw new RuntimeException('Expected schema 077');
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$t,$p,$url,hash('sha256',$url,true)]);
    $id=(int)$db->lastInsertId();
    $check=$db->prepare("INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,http_status,issues,passed,report_json,checked_at)
        VALUES(?,?,?,?,200,0,1,?,'2026-10-28 10:00:00')");
    $values=[$t,$p,$id,$u,json_encode($report,JSON_THROW_ON_ERROR)];
    $check->execute($values);
    $check->execute($values);
    $db->prepare("INSERT INTO seo_page_link_snapshots(tenant_id,project_id,url_id,links_json,captured_at)
        VALUES(?,?,?,?,'2026-10-28 10:00:00')")->execute([$t,$p,$id,$legacy]);
    foreach(['APPLIED','SKIP'] as $action){
        $process=proc_open([PHP_BINARY,'scripts/migrate.php','--apply'],[1=>['pipe','w']],$pipes,dirname(__DIR__,2));
        if(!is_resource($process))throw new RuntimeException('Migration did not start');
        $out=stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if(proc_close($process)!==0||!str_contains($out,"$action 078_link_snapshot_check.sql"))
            throw new RuntimeException('Migration did not complete');
    }
    $row=$db->prepare('SELECT links_json,check_id FROM seo_page_link_snapshots WHERE tenant_id=? AND project_id=? AND url_id=?');
    $row->execute([$t,$p,$id]);
    if($row->fetch(PDO::FETCH_ASSOC)!==['links_json'=>$legacy,'check_id'=>null])throw new RuntimeException('Legacy evidence was rewritten');
    $pick=fn()=>ComparisonPagePicker::rows($db,$t,$p,$u,ProjectComparisonView::pickerGrid([],'en'));
    if($pick())throw new RuntimeException('Legacy data attributed to a check');
    $check->execute($values);
    $current=(int)$db->lastInsertId();
    ProjectLinkSnapshotRepository::store($db,$t,$p,$u,$id,$report,[],$current);
    $pages=$pick();
    if(count($pages)!==1||(int)$pages[0]['check_id']!==$current)throw new RuntimeException('Recheck not selectable');
    echo "PASS 077 to 078, unchanged legacy data, repeat migration, exact recheck restores eligibility\n";
} finally {
    foreach(['seo_page_link_snapshots','seo_page_checks','project_urls'] as $table)
        $db->prepare("DELETE FROM $table WHERE tenant_id=? AND project_id=?")->execute([$t,$p]);
    $f->cleanup();
}
