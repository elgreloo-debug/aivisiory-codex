<?php
declare(strict_types=1);
require_once 'tests/support/LargeDatasetFixture.php';
require_once 'src/Security.php';
require_once 'src/Seo/PageAnalyzer.php';
require_once 'src/Seo/PageCheckHistory.php';
require_once 'src/Seo/ActionProgressRepository.php';
require_once 'src/Research/CompletedReviews.php';
require_once 'src/Research/ServiceDigest.php';
use AIVisiory\Research\{CompletedReviews,ServiceDigest};
use AIVisiory\Seo\{PageAnalyzer,PageCheckHistory,ActionProgressRepository,StoredActionPlan};

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test')exit(77);
$f=new LargeDatasetFixture();
$db=$f->db;$t=$f->tenant;$p=$f->projects[0];$u=$f->user;
try{
    $stage=fn($user,$project)=>ServiceDigest::startState($db,$t,$user,$project);
    if($stage($u,$p)['stage']!=='empty')throw new RuntimeException('wrong first step');
    $url='https://large.example/test';
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$t,$p,$url,hash('sha256',$url,true)]);
    $id=(int)$db->lastInsertId();
    if($stage($u,$p)['stage']!=='ready')throw new RuntimeException('saved page ignored');
    $expect=function(string $state)use($db,$t,$p,$u){
        $rows=CompletedReviews::recent($db,$t,$u,$p);
        if(count($rows)!==1||$rows[0]['state']!==$state)throw new RuntimeException("Expected $state received ".($rows[0]['state']??'missing'));
        foreach(['ru','ua','en'] as $lang)if(!str_contains(CompletedReviews::render($rows,$p,$lang),'finding=h1'))throw new RuntimeException('no link');
    };
    $html='<html><head><title>Test page</title></head><body>Sample</body></html>';
    $a=PageAnalyzer::analyze($html,$url);
    $b=PageAnalyzer::analyze(str_replace('Sample','<h1>Sample</h1>',$html),$url);
    $save=fn($report)=>PageCheckHistory::save($db,$t,$p,$id,$u,$report);
    $initial=$save($a);
    $checked=$stage($u,$p);
    if($checked['stage']!=='checked'||(int)$checked['id']!==$initial||$stage($f->other,$p)['stage']!=='ready'
        ||$stage($u,$f->projects[1])['stage']!=='empty')throw new RuntimeException('check scope');
    foreach(['ru','uk','en'] as $lang){
        $view=ServiceDigest::render([],$p,$lang,$checked);
        if(!str_contains($view,"url_id=$id&amp;check_id=$initial"))throw new RuntimeException('check link');
    }
    (new ActionProgressRepository($db))->save($t,$p,$id,$u,StoredActionPlan::prepare($a),'h1','DONE');
    $db->prepare("UPDATE seo_page_checks SET checked_at='2025-01-01 00:00:00' WHERE id=?")->execute([$initial]);
    $db->prepare("UPDATE seo_action_progress SET updated_at='2025-01-02 00:00:00' WHERE tenant_id=?")->execute([$t]);
    $expect('PENDING');
    $save($a);$expect('RETRY');
    $save($b);$expect('FIXED');
    $save($a);$expect('RETRY');
    if(CompletedReviews::recent($db,$t,$f->other,$p)!==[])throw new RuntimeException('private progress leaked');
    $db->prepare("UPDATE seo_action_progress SET fingerprint=REPEAT('a',64),updated_at='2025-01-02 00:00:00' WHERE tenant_id=?")->execute([$t]);
    $expect('UNKNOWN');
    echo "PASS pending, unresolved, fixed, regression, user isolation, mismatched evidence\n";
}finally{
    foreach(['seo_action_progress','seo_page_checks','project_urls'] as $table)
        $db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
    $f->cleanup();
}
