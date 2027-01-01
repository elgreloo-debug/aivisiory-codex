<?php
declare(strict_types=1);

use AIVisiory\Dashboard\ProjectComparisonView as View;
use AIVisiory\Seo\ComparisonPagePicker as Picker;

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Seo/ComparisonPagePicker.php';
require_once __DIR__.'/../../src/Dashboard/ProjectComparisonView.php';

function checkPicker(bool $ok,string $why):void {
    if(!$ok)throw new RuntimeException($why);
}
function denyPicker(callable $operation,string $message):void {
    try{$operation();}
    catch(InvalidArgumentException|DomainException|RuntimeException $e){
        if($e->getMessage()!==$message)throw $e;
        return;
    }
    throw new RuntimeException('Missing refusal '.$message);
}

$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$other]=$f->projects;
$t=$f->tenant;
$u=$f->user;
try {
    $db->beginTransaction();
    $insert=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
    $links=$db->prepare("INSERT INTO seo_page_link_snapshots(tenant_id,project_id,url_id,links_json,captured_at)
        VALUES(?,?,?,'[]',?)");
    $checks=$db->prepare('INSERT INTO seo_page_checks(tenant_id,project_id,url_id,user_id,http_status,
        issues,passed,report_json,checked_at) VALUES(?,?,?,?,?,0,1,?,?)');
    $record=function(int $p,int $id,string $url,string $source='LIVE_HTML',int $status=200,
                     string $time='2026-01-08 11:00:00')use($db,$t,$u,$checks):int {
        $checks->execute([$t,$p,$id,$u,$status,json_encode(['source'=>$source,'url'=>$url],JSON_THROW_ON_ERROR),$time]);
        return (int)$db->lastInsertId();
    };
    $add=function(int $p,string $url,bool $withSnapshot=true)use($db,$t,$insert,$links):int {
        $insert->execute([$t,$p,$url,hash('sha256',$url,true)]);
        $id=(int)$db->lastInsertId();
        if($withSnapshot)$links->execute([$t,$p,$id,'2026-01-08 12:00:00']);
        return $id;
    };
    $load=function(array $args=[],?int $snapshot=null,string $lang='en')use($db,$t,$project,$u):array {
        return Picker::rows($db,$t,$project,$u,View::pickerGrid($args,$lang),$snapshot);
    };
    $idList=static fn(array $rows):array=>array_map('intval',array_column($rows,'id'));
    $ids=$checkIds=$urls=[];
    for($i=0;$i<203;$i++){
        $urls[$i]='https://large.example/'.($i===0?'':sprintf('page-%03d',$i)).($i===1?'?x=_%25&y=42':'');
        $ids[$i]=$add($project,$urls[$i]);
        $checkIds[$i]=$record($project,$ids[$i],$urls[$i]);
    }
    $foreign=$add($other,'https://second.example/');
    $record($other,$foreign,'https://second.example/');
    $bad=[];
    foreach(['wrong-case','bad-source','no-check','old-snapshot','missing-snapshot','latest-failed'] as $kind){
        $url='https://large.example/'.$kind;
        $id=$bad[$kind]=$add($project,$url,$kind!=='missing-snapshot');
        if($kind==='no-check')continue;
        $record($project,$id,$kind==='wrong-case'?strtoupper($url):$url,
            $kind==='bad-source'?'HTTP_STATUS_ONLY':'LIVE_HTML',200,
            $kind==='old-snapshot'?'2026-01-08 12:00:01':'2026-01-08 11:00:00');
        if($kind==='latest-failed')$record($project,$id,$url,'HTTP_STATUS_ONLY',404);
    }
    $first=$load();
    $snapshot=(int)$first[0]['snapshot'];
    checkPicker((int)$first[0]['total']===203&&count($first)===20&&$idList($first)===array_slice(array_reverse($ids),0,20),
        'Only latest successful exact-URL checks with fresh snapshots may appear');
    checkPicker(!isset($first[0]['report_json'])&&!isset($first[0]['links_json']),'Metadata only');
    $newId=$add($project,'https://large.example/newer');
    $record($project,$newId,'https://large.example/newer');
    $all=$idList($first);
    for($page=2;$page<=11;$page++){
        $next=$load(['pick_fragment'=>'1','pick_page'=>(string)$page],$snapshot);
        checkPicker(count($next)===($page===11?3:20),'Bounded page '.$page);
        array_push($all,...$idList($next));
    }
    checkPicker($all===array_reverse($ids)&&(int)$load()[0]['total']===204,'Stable snapshot, includes oldest URL outside first 200');
    foreach(['asc'=>[0,0],'desc'=>[202,202]] as $dir=>[$urlIndex,$dateIndex]){
        checkPicker((int)$load(['pick_sort'=>'url','pick_dir'=>$dir],$snapshot)[0]['id']===$ids[$urlIndex],'URL sort '.$dir);
        // Dates are tied. The stable tie-breaker must be independent of the requested direction.
        checkPicker((int)$load(['pick_sort'=>'date','pick_dir'=>$dir],$snapshot)[0]['id']===$ids[202],'Date tie '.$dir);
    }
    $db->prepare("UPDATE seo_page_link_snapshots SET captured_at='2026-01-08 13:00:00' WHERE url_id=? AND tenant_id=? AND project_id=?")
        ->execute([$ids[0],$t,$project]);
    checkPicker((int)$load(['pick_sort'=>'date','pick_dir'=>'desc'],$snapshot)[0]['id']===$ids[0]
        &&(int)$load(['pick_sort'=>'date','pick_dir'=>'asc'],$snapshot)[0]['id']===$ids[202],'Snapshot time sort');
    foreach(['en'=>'Compare','ru'=>'Сравнить','uk'=>'Порівняти'] as $lang=>$label){
        $args=['pick_q'=>'_%25','pick_fragment'=>'1'];
        $rows=$load($args,$snapshot,$lang);
        checkPicker($idList($rows)===[$ids[1]],'Literal URL search '.$lang);
        $html=View::pickerTable($rows,View::pickerGrid($args,$lang),$project,null,$snapshot);
        checkPicker(str_starts_with($html,'<div data-grid-result="pick_"')&&str_contains($html,$label)
            &&str_contains($html,'data-pick-target')&&str_contains($html,'data-pick-page')
            &&str_contains($html,'data-check-id="'.$checkIds[1].'"')&&str_contains($html,'&amp;y=42')
            &&!preg_match('/<form|<script|csrf|comparison_ids/',$html),'Compact safe picker fragment '.$lang);
    }
    $html=View::render([],$first,'csrf-marker','en',$project);
    checkPicker(substr_count($html,'csrf-marker')===1&&str_contains($html,'data-grid="pick_"')
        &&str_contains($html,'data-grid-more')&&str_contains($html,'pick_snapshot='.$snapshot)
        &&str_contains($html,'pick_page=2')&&str_contains($html,'id="comparison-selection"')
        &&strpos($html,'</form>',strpos($html,'id="project-comparison-form"'))<strpos($html,'id="pick_rows"'),
        'POST and GET forms are independent');
    checkPicker(!str_contains(View::render([],[$first[0]],'csrf-marker','en',$project),'id="project-comparison-form"'),
        'One page cannot form a pair');
    foreach([['pick_page'=>'0'],['pick_sort'=>'report_json'],['pick_dir'=>'other'],['pick_q'=>['x']],['pick_blocks'=>'2']] as $args){
        try{View::pickerGrid($args,'en');throw new RuntimeException('Accepted invalid picker input');}
        catch(InvalidArgumentException){}
    }
    $validate=fn(array $others)=>Picker::assertCurrent($db,$t,$project,$u,$ids[0],$checkIds[0],$others);
    $validate(array_slice($ids,1,25));
    foreach([...array_values($bad),$foreign] as $id)denyPicker(fn()=>$validate([$id]),'COMPARISON_PAGES_CHANGED');
    denyPicker(fn()=>$validate([$ids[0]]),'DUPLICATE_COMPARISON_ID');
    denyPicker(fn()=>$validate(array_slice($ids,1,26)),'INVALID_SELECTION');
    $record($project,$ids[1],$urls[1],'HTTP_STATUS_ONLY',404);
    denyPicker(fn()=>$validate([$ids[1]]),'COMPARISON_PAGES_CHANGED');
    $record($project,$ids[0],$urls[0]);
    denyPicker(fn()=>$validate([$ids[2]]),'COMPARISON_PAGES_CHANGED');
    foreach(['projects'=>['archived_at','id=?',[$project]],
             'project_memberships'=>['revoked_at','project_id=? AND user_id=?',[$project,$u]],
             'tenant_memberships'=>['revoked_at','tenant_id=? AND user_id=?',[$t,$u]]] as $table=>[$column,$where,$args]){
        $db->prepare("UPDATE $table SET $column=UTC_TIMESTAMP() WHERE $where")->execute($args);
        denyPicker($load,'FORBIDDEN');
        denyPicker(fn()=>Picker::assertCurrent($db,$t,$project,$u,$ids[2],$checkIds[2],[$ids[3]]),'COMPARISON_PAGES_CHANGED');
        $db->prepare("UPDATE $table SET $column=NULL WHERE $where")->execute($args);
    }
    echo "PASS comparison picker, 203 eligible URLs, page 11, latest HTML, exact scope, draft controls and revalidation\n";
} finally {
    $f->cleanup();
}
