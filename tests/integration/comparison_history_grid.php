<?php
declare(strict_types=1);

use AIVisiory\Dashboard\ProjectComparisonView as View;
use AIVisiory\Seo\ProjectComparisonReportStore as Reports;

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Seo/ProjectComparisonReportStore.php';
require_once __DIR__.'/../../src/Dashboard/ProjectComparisonView.php';

function checkComparisonHistory(bool $pass,string $message):void {
    if(!$pass)throw new RuntimeException($message);
}

$f=new LargeDatasetFixture();
$db=$f->db;
[$project,$otherProject]=$f->projects;
$t=$f->tenant;
$u=$f->user;
try {
    // All test rows are transactional and never require a site fetch.
    $db->beginTransaction();
    $urls=[];
    $url=function(int $p,string $address)use($db,$t,&$urls):int {
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
            ->execute([$t,$p,$address,hash('sha256',$address,true)]);
        $id=(int)$db->lastInsertId();
        $urls[$id]=$address;
        return $id;
    };
    $target=$url($project,'https://large.example/apple');
    $different=$url($project,'https://large.example/zeta');
    $special=$url($project,'https://large.example/rare?x=_%25&lang=uk');
    $foreign=$url($otherProject,'https://second.example/foreign');

    $query=$db->prepare('INSERT INTO project_comparison_reports
        (tenant_id,project_id,user_id,target_url_id,base_report_id,comparison_mode,request_key,input_sha256,source,report_json,created_at)
        VALUES(?,?,?,?,1,?,?,?,?,?,?)');
    $insert=function(int $p,int $user,int $page,string $mode,int $index)use($db,$t,$urls,$query):int {
        $report=['url'=>$urls[$page],'source'=>'LIVE_HTML','canonical_factor_report'=>['factors'=>[
            'A19'=>['status'=>'OBSERVED','evidence'=>['selected_sample_incoming_links'=>$index]]
        ]]];
        // MySQL must never sort full reports when resolving an older comparison.
        if($index===2)$report['test_evidence']=str_repeat('x',600000);
        $source=$mode==='links'?'USER_SUPPLIED_PROJECT_PAGE_LINKS':'USER_SUPPLIED_KEYWORD_TARGETS';
        $query->execute([$t,$p,$user,$page,$mode,bin2hex(random_bytes(16)),random_bytes(32),$source,
            json_encode($report,JSON_THROW_ON_ERROR),sprintf('2026-03-15 10:%02d:00',55-$index)]);
        return (int)$db->lastInsertId();
    };
    $ids=[];
    for($index=1;$index<=43;$index++){
        $page=match($index){1,2,41,43=>$target,4=>$special,default=>$different};
        $ids[$index]=$insert($project,$u,$page,$index===41?'keywords':'links',$index);
        if($index===42){
            $otherId=$insert($project,$f->other,$target,'links',50);
            $foreignId=$insert($otherProject,$u,$foreign,'links',51);
        }
    }
    $read=function(array $params=[],string $locale='en',?int $cursor=null)use($db,$t,$project,$u):array {
        $grid=View::historyGrid($params,$locale);
        return Reports::history($db,$t,$project,$u,$grid,View::modes($locale),$cursor);
    };
    $keys=static fn(array $rows):array=>array_map('intval',array_column($rows,'id'));

    $first=$read();
    $snapshot=(int)$first[0]['snapshot'];
    checkComparisonHistory($snapshot===$ids[43]&&count($first)===20&&(int)$first[0]['total']===43
        &&!isset($first[0]['report_json']),'First slice excludes report bodies, other projects and other users');
    $current=Reports::get($db,$t,$project,$u,$ids[43]);
    $previous=Reports::previous($db,$t,$project,$u,$ids[43]);
    checkComparisonHistory(($previous['id']??0)===$ids[2]&&!in_array($ids[2],$keys($first),true),
        'Nearest earlier report is outside first slice and matches user, page and mode');
    checkComparisonHistory(Reports::previous($db,$t,$project,$u,$ids[1])===null
        &&Reports::previous($db,$t,$project,$u,$ids[41])===null
        &&Reports::previous($db,$t,$project,$u,$otherId)===null
        &&Reports::previous($db,$t,$project,$u,$foreignId)===null,'No predecessor outside scope');

    $html=View::render([],[],'','en',$project,$current,false,$first,$previous,View::historyGrid([],'en'));
    checkComparisonHistory(str_contains($html,'2 → 43')&&str_contains($html,'data-grid="comparison_"')
        &&str_contains($html,'comparison_snapshot='.$snapshot)&&str_contains($html,'comparison_page=2')
        &&str_contains($html,'data-grid-more')&&str_contains($html,'aria-current="true"'),'Reopenable first window and comparison delta');
    $insert($project,$u,$target,'links',44);
    $next=['comparison_fragment'=>'1','comparison_page'=>'2'];
    $second=$read($next,'en',$snapshot);
    $last=$read(['comparison_page'=>'3'],'en',$snapshot);
    checkComparisonHistory(count($second)===20&&count($last)===3
        &&$keys([...$first,...$second,...$last])===array_reverse($ids)
        &&(int)$read()[0]['total']===44,'Stable 20 + 20 + 3, latest addition only on new snapshot');
    checkComparisonHistory(Reports::previous($db,$t,$project,$u,$ids[43])['id']===$ids[2],
        'Selected report ignores newer saves');
    $html=View::historyTable($second,View::historyGrid($next,'en'),$project,$ids[43],$snapshot);
    checkComparisonHistory(str_starts_with($html,'<div data-grid-result="comparison_"')&&!str_contains($html,'<form')
        &&!str_contains($html,'<script')&&!str_contains($html,'csrf')&&substr_count($html,'data-row-id=')===20
        &&str_contains($html,'comparison_page=3')&&str_contains($html,'report_id='.$ids[43]),'Compact second slice preserves selected report');

    foreach(['id'=>[1,43],'url'=>[43,42],'date'=>[43,1],'mode'=>[43,41]] as $column=>$indices){
        foreach(['asc','desc'] as $i=>$direction){
            $rows=$read(['comparison_sort'=>$column,'comparison_dir'=>$direction],'en',$snapshot);
            checkComparisonHistory((int)$rows[0]['id']===$ids[$indices[$i]],"Unexpected $column $direction order");
        }
    }
    foreach(['ru'=>'Ключевые слова','uk'=>'Ключові слова','en'=>'Keywords'] as $lang=>$mode){
        $params=['comparison_q'=>mb_strtoupper($mode,'UTF-8'),'comparison_fragment'=>'1'];
        $rows=$read($params,$lang,$snapshot);
        $html=View::historyTable($rows,View::historyGrid($params,$lang),$project);
        checkComparisonHistory($keys($rows)===[$ids[41]]&&str_contains($html,$mode)
            &&str_contains($html,'lang='.$lang)&&str_contains($html,'comparison_q='),'Localized mode search '.$lang);
    }
    foreach(['_%25'=>4,'10:51:00'=>4,'#'.$ids[43]=>43] as $term=>$index){
        $rows=$read(['comparison_q'=>$term],'en',$snapshot);
        checkComparisonHistory($keys($rows)===[$ids[$index]],'Exact literal search '.$term);
    }
    $params=['comparison_q'=>'_%25','comparison_fragment'=>'1'];
    $html=View::historyTable($read($params),View::historyGrid($params,'en'),$project);
    checkComparisonHistory(str_contains($html,'?x=_%25&amp;lang=uk')&&!str_contains($html,'data-grid-more')
        &&!$read(['comparison_q'=>'foreign']),'Escaped URL, no phantom next page or foreign match');
    foreach([['comparison_blocks'=>'2'],['comparison_q'=>['x']],['comparison_page'=>'0'],
             ['comparison_sort'=>'report_json'],['comparison_dir'=>'x'],['comparison_fragment'=>'true']] as $invalid){
        try{View::historyGrid($invalid,'en');throw new RuntimeException('Invalid parameters accepted');}
        catch(InvalidArgumentException){}
    }
    foreach(['projects'=>['archived_at','id=?',[$project]],
             'project_memberships'=>['revoked_at','project_id=? AND user_id=?',[$project,$u]],
             'tenant_memberships'=>['revoked_at','tenant_id=? AND user_id=?',[$t,$u]]] as $table=>[$column,$where,$args]){
        $db->prepare("UPDATE $table SET $column=UTC_TIMESTAMP() WHERE $where")->execute($args);
        foreach([$read,fn()=>Reports::previous($db,$t,$project,$u,$ids[43])] as $operation){
            try{$operation();throw new RuntimeException('Access after revocation '.$table);}
            catch(RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;}
        }
        $db->prepare("UPDATE $table SET $column=NULL WHERE $where")->execute($args);
    }
    echo "PASS comparison history, 43 rows and new save, localized filters, compact fragments, isolation and full-history predecessor\n";
} finally {
    $f->cleanup();
}
