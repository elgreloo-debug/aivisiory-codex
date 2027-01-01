<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{CompactServiceResponse as Compact,ReportDetailGrid as Grid,Store,View};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/CompactServiceResponse.php';
function linkCheck(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$f=new LargeDatasetFixture();
$db=$f->db;
$t=$f->tenant;
$u=$f->user;
[$project,$other]=$f->projects;
try{
    $page='https://large.example/source';
    $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
        ->execute([$t,$project,$page,hash('sha256',$page,true)]);
    $id=(int)$db->lastInsertId();
    $fixture=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true,32,JSON_THROW_ON_ERROR);
    $sample=$fixture['inputs']['broken_links'];
    $tags='';$http=[];
    for($i=1;$i<=200;$i++){
        $target=($i%2?'https://large.example':'https://outside.example').'/products/'.sprintf('%03d',$i);
        if($i===199)$target.='?x=_%25&y=1';
        $code=[1=>200,2=>403,3=>429,4=>503,5=>302,6=>999,199=>410][$i]??404;
        $tags.=str_repeat('<a href="'.htmlspecialchars($target).'">Item</a>',$i===199?5:1);
        $http[]=['url'=>$target,'status'=>$code,'observed_at'=>sprintf('2026-10-26T10:%02d:%02dZ',intdiv($i,60),$i%60)];
    }
    $data=['html'=>str_replace('<a href="/missing">Details</a>',$tags,$sample['html']),'link_responses'=>$http];
    $key=bin2hex(random_bytes(16));
    $save=fn()=>Store::save($db,$t,$u,$project,'broken_links',$data,$key,'ru',$id);
    $rid=$save()['report_id'];
    linkCheck($save()['replayed'],'Duplicate save');
    $saved=Store::get($db,$t,$u,$project,$rid);
    $compact=Compact::prepare($saved,'compact');
    $short=strlen(json_encode($compact,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    $full=strlen(json_encode($saved,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    linkCheck(($compact['detail_grid']['count']??0)===200&&($compact['detail_grid']['recommendations_count']??0)===194
        &&$short<40000&&$full>500000&&!str_contains(json_encode($compact),'products'),'Compact scope '.$short);
    linkCheck(Compact::prepare($saved,null)===$saved,'Full report');
    $bad=$saved;
    $bad['result']['recommendations'][0]['evidence']['observations']['url']='https://mismatch.example/';
    linkCheck(Compact::prepare($bad,'compact')===$bad,'Mismatched recommendation');
    $load=fn(array $input=[],string $lang='ru')=>Grid::render($db,$t,$u,$project,$rid,$lang,$input);
    $ids=static function(string $html):array{
        preg_match_all('/data-row-id="(\d+)"/',$html,$matches);
        return array_map('intval',$matches[1]);
    };
    $first=$load();
    linkCheck(count($ids($first))===20&&$ids($first)[0]===199&&str_contains($first,'data-grid-more'),'Highest occurrences first');
    $panel=View::render($saved,'ru',$first);
    linkCheck(substr_count($panel,'class="query-advice"')===20&&!str_contains($panel,'products/180')
        &&str_contains($panel,'#detail_rows'),'Only matched advice in visible rows');
    $all=[];
    for($n=1;$n<=10;$n++){
        $fragment=$load(['detail_fragment'=>'1','detail_page'=>(string)$n]);
        linkCheck(str_starts_with($fragment,'<div data-grid-result="detail_"')&&count($ids($fragment))===20,'Page '.$n);
        $all=array_merge($all,$ids($fragment));
    }
    sort($all);
    linkCheck($all===range(1,200),'Exactly once across ties');
    foreach(['url','status','result','kind','occurrences','position','date'] as $column){
        $sorted=fn($dir)=>$ids($load(['detail_sort'=>$column,'detail_dir'=>$dir]));
        linkCheck($sorted('asc')!==$sorted('desc'),'Direction '.$column);
    }
    foreach(['ru'=>['Доступ ограничен','Что исправить'],'uk'=>['Доступ обмежено','Що виправити'],'en'=>['Restricted access','What to fix']] as $lang=>[$label,$tip]){
        $filtered=$load(['detail_q'=>$label],$lang);
        linkCheck($ids($filtered)===[2]&&!str_contains($filtered,'query-advice'),'Localized filter '.$lang);
        $literal=$load(['detail_q'=>'_%25'],$lang);
        linkCheck($ids($literal)===[199]&&str_contains($literal,$tip)&&str_contains($literal,'&amp;y=1')
            &&!str_contains($literal,'products/198'),'Literal filter and advice '.$lang);
    }
    foreach([[$f->other,$project],[$u,$other]] as [$member,$pid]){
        try{Grid::render($db,$t,$member,$pid,$rid,'en',[]);throw new LogicException('Cross-scope leak');}
        catch(RuntimeException $e){linkCheck($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','Denied');}
    }
    $db->prepare('UPDATE projects SET archived_at=UTC_TIMESTAMP() WHERE id=?')->execute([$project]);
    try{$load();throw new LogicException('Archive leak');}catch(RuntimeException $e){linkCheck($e->getMessage()==='LOCAL_REPORT_NOT_FOUND','Archived');}
    echo "PASS link responses 200 rows, 194 issues, 10 windows, 7 sorts, 3 locales, isolation, compact $short full $full\n";
} finally {
    if($db->inTransaction())$db->rollBack();
    foreach(['service_runs','project_urls'] as $table)$db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$t]);
    $f->cleanup();
}
