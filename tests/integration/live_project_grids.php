<?php
declare(strict_types=1);
use AIVisiory\Dashboard\{ProjectLifecycle,ProjectHistoryView,ProjectRepository};
use AIVisiory\Ui\Grid;
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Dashboard/ProjectLifecycle.php';
require_once __DIR__.'/../../src/Dashboard/ProjectHistoryView.php';
function gridDbCheck(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
}
$f=new LargeDatasetFixture();
$db=$f->db;
[$one,$two]=$f->projects;
$t=$f->tenant;$u=$f->user;
try {
    ProjectLifecycle::archive($db,$t,$u,$one);
    ProjectLifecycle::restore($db,$t,$u,$one);
    ProjectLifecycle::archive($db,$t,$u,$one);
    ProjectLifecycle::archive($db,$t,$u,$two);
    $archives=static function(string $search,int $page=1)use($db,$t,$u):array {
        $grid=Grid::live(['grid_q'=>$search,'grid_page'=>$page,'grid_dir'=>'asc','grid_fragment'=>'1'],'en',1,['host'=>'Site']);
        return ProjectRepository::listArchivedForManager($db,$t,$u,1,$grid);
    };
    gridDbCheck((int)$archives('example')[0]['total']===2&&(int)$archives('example',2)[0]['id']===$two,'ordered archive pagination');
    gridDbCheck((int)$archives('SECOND')[0]['id']===$two,'find archived domain beyond first page');
    foreach (['%','_','nonexistent'] as $term) gridDbCheck($archives($term)===[],'literal archive search');
    $history=static function(string $lang,string $term,int $before=PHP_INT_MAX)use($db,$t,$u,$one):array {
        $grid=Grid::live(['grid_q'=>$term,'grid_fragment'=>'1'],$lang,1,['action'=>'Action']);
        $actions=array_intersect_key(ProjectHistoryView::words($lang),array_flip(['ARCHIVED','RESTORED']));
        return ProjectLifecycle::events($db,$t,$u,$one,1,$before,$grid,$actions);
    };
    foreach (['en'=>'restored','ru'=>'ВОССТАНОВЛЕНИЕ','uk'=>'відновлення'] as $lang=>$term) {
        $events=$history($lang,$term);
        gridDbCheck(count($events)===1&&(int)$events[0]['total']===1&&$events[0]['event_type']==='RESTORED','localized search');
        gridDbCheck($history($lang,$term,(int)$events[0]['id'])===[],'cursor boundary');
    }
    gridDbCheck((int)$history('en','Archived')[0]['total']===2,'no events from other project');
    $db->prepare("UPDATE tenant_memberships SET role='reader' WHERE tenant_id=? AND user_id=?")->execute([$t,$u]);
    foreach ([fn()=>$archives(''),fn()=>$history('en','')] as $request) {
        try { $request(); throw new LogicException('revoked access'); }
        catch (RuntimeException $e) { gridDbCheck($e->getMessage()==='FORBIDDEN','denied response'); }
    }
    echo "PASS archive and history MySQL search, ordering, locale, cursor and role revocation\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    $db->prepare('DELETE FROM project_lifecycle_events WHERE tenant_id=?')->execute([$t]);
    $f->cleanup();
}
