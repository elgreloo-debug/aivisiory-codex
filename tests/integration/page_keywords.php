<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(77);
use AIVisiory\Seo\{PageKeywordStore,PageReportPipeline,PageCheckHistory};
use AIVisiory\ServiceWorkbench\Store;
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Seo/PageKeywordStore.php';
require_once __DIR__.'/../../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../../src/Seo/PageCheckHistory.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';

function keywordCheck(bool $ok,string $reason):void {
    if (!$ok) throw new RuntimeException($reason);
}
function keywordReject(callable $attempt,string $reason):void {
    try { $attempt(); } catch (Throwable $e) {
        if ($e->getMessage()!==$reason) throw $e;
        return;
    }
    throw new RuntimeException('Expected '.$reason);
}

$f=new LargeDatasetFixture();
$db=$f->db;
$tenant=$f->tenant;
$user=$f->user;
$other=$f->other;
[$project,$second]=$f->projects;
try {
    $url='https://large.example/tea';
    $otherUrl='https://large.example/Tea';
    $ids=[];
    foreach ([$url,$otherUrl] as $address) {
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
           ->execute([$tenant,$project,$address,hash('sha256',$address,true)]);
        $ids[]=(int)$db->lastInsertId();
    }
    [$a,$b]=$ids;
    $load=static fn()=>PageKeywordStore::read($db,$tenant,$user,$project,$a);
    $save=static fn(int $revision,array $list)=>PageKeywordStore::save($db,$tenant,$user,$project,$a,$revision,$list);
    $first=$load();
    keywordCheck($first['url']===$url && !$first['keywords'] && $first['revision']===0 && !$first['queries'],'empty');
    keywordCheck($save(0,[])===0,'no-op');
    keywordCheck($save(0,[' Чай ','чай','Green tea'])===1 && $save(0,['Чай','Green tea'])===1,'normalized replay');
    keywordReject(fn()=>$save(0,['new tab']),'KEYWORDS_CONFLICT');
    keywordReject(fn()=>$save(2,['Чай','Green tea']),'KEYWORDS_CONFLICT');
    keywordReject(fn()=>$save(1,['<script>']),'INVALID_KEYWORD');
    keywordCheck($load()['keywords']===['Чай','Green tea'],'stale and invalid writes');
    keywordCheck(!PageKeywordStore::read($db,$tenant,$user,$project,$b)['keywords'],'URL isolation');
    keywordCheck(!PageKeywordStore::read($db,$tenant,$other,$project,$a)['keywords'],'member isolation');
    keywordReject(fn()=>PageKeywordStore::read($db,$tenant,$user,$second,$a),'FORBIDDEN');
    keywordReject(fn()=>PageKeywordStore::save($db,$tenant+1,$user,$project,$a,0,['wrong']),'FORBIDDEN');

    $html='<html><head><title>Green tea</title><meta name="description" content="Tea from Japan"></head>'.
        '<body><h1>Чай</h1><h2>Sencha</h2><h3>Gyokuro</h3></body></html>';
    foreach ([[$a,$user,$url,'old'],[$a,$user,$url,'Green tea'],[$a,$other,$url,'private'],[$b,$user,$otherUrl,'wrong URL']] as [$id,$actor,$address,$title]) {
        $report=PageReportPipeline::analyze(str_replace('Green tea',$title,$html),$address);
        PageCheckHistory::save($db,$tenant,$project,$id,$actor,$report);
    }
    // Real reports with hundreds of checks exceed the default MySQL sort buffer.
    $db->prepare("UPDATE seo_page_checks SET report_json=JSON_SET(report_json,'$.extra',REPEAT('x',400000))
        WHERE tenant_id=? AND project_id=? AND user_id=? AND url_id=?")->execute([$tenant,$project,$user,$a]);
    $period=['start'=>'2026-12-01','end'=>'2026-12-31'];
    $row=['clicks'=>2,'impressions'=>100,'position'=>3];
    foreach ([[$a,$user,$url,'tea'],[$a,$other,$url,'private'],[$b,$user,$otherUrl,'other URL']] as [$id,$actor,$address,$query]) {
        Store::save($db,$tenant,$actor,$project,'gsc_queries',$period+['gsc_export'=>'query','factor_context'=>[],
            'rows'=>[['query'=>$query,'url'=>$address]+$row,['query'=>'123','url'=>$address,'impressions'=>500]+$row]],
            bin2hex(random_bytes(16)),'en',$id);
    }
    Store::save($db,$tenant,$user,$project,'gsc_queries',$period+['gsc_export'=>'project_query','_input_origin'=>'USER_IMPORTED',
        'rows'=>[['query'=>'project only']+$row]],bin2hex(random_bytes(16)),'en');
    $saved=$load();
    keywordCheck($saved['queries']===['123','tea'],'only exact URL queries by impressions');
    keywordCheck($saved['fields']===['title'=>'Green tea','h1'=>'Чай','description'=>'Tea from Japan','headings'=>['Sencha','Gyokuro']],'latest SEO fields');
    keywordCheck($save(1,[])===2 && $save(1,[])===2 && !$load()['keywords'],'clear and replay');
    keywordReject(fn()=>$save(0,['resurrect']),'KEYWORDS_CONFLICT');
    foreach ([
        ["projects","id=$project","archived_at"],
        ["project_memberships","tenant_id=$tenant AND project_id=$project AND user_id=$user","revoked_at"],
        ["tenant_memberships","tenant_id=$tenant AND user_id=$user","revoked_at"]
    ] as [$table,$where,$date]) {
        $db->exec("UPDATE $table SET $date=UTC_TIMESTAMP() WHERE $where");
        keywordReject($load,'FORBIDDEN');
        keywordReject(fn()=>$save(2,[]),'FORBIDDEN');
        $db->exec("UPDATE $table SET $date=NULL WHERE $where");
        keywordCheck($load()['revision']===2,'lost access state');
    }
    echo "PASS page keyword isolation, stale writes, removal, latest SEO and GSC evidence, membership and archive\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    foreach (['page_keywords','service_runs','seo_page_checks','project_urls'] as $table)
        $db->prepare("DELETE FROM $table WHERE tenant_id=? AND project_id=?")->execute([$tenant,$project]);
    $f->cleanup();
}
