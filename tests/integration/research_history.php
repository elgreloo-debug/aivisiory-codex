<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Research/History.php';
use AIVisiory\Research\History;
function verifyHistory(bool $ok):void{if(!$ok)throw new RuntimeException('line '.debug_backtrace()[0]['line']);}
function refuseHistory(callable $fn):void{
    try{$fn();}catch(InvalidArgumentException|JsonException){return;}catch(RuntimeException $e){if($e->getMessage()==='FORBIDDEN')return;throw $e;}
    throw new RuntimeException('should reject');
}
$f=new LargeDatasetFixture();
try{
    $db=$f->db;
    $h=new History($db,$f->tenant,$f->user,$f->projects[0],'large.example');
    $nonce=bin2hex(random_bytes(16));
    $url='https://large.example/a';
    foreach([',',";","\t"] as $separator){
        $csv="\xEF\xBB\xBFkeyword,target\nTest,$url\ntest,$url";
        $csv=str_replace(',',$separator,$csv);
        $id=$h->save(1,'tag',$csv,$nonce);
        verifyHistory($h->save(1,'tag',$csv,$nonce)===$id);
        verifyHistory(count($h->page(1,$id)['selected']['rows'])===1);
    }
    $line=json_encode(['keyword'=>'test','target'=>$url]);
    $h->save(1,'jsonl',"$line\n$line",$nonce);
    $h->save(1,'gsc',json_encode(['rows'=>[['keys'=>['test',$url],'clicks'=>2]]]),$nonce);
    verifyHistory(count($h->page(1)['items'])===5);
    foreach(['я','ї','x'] as $letter){
        $label=str_repeat($letter,100);
        $version=$h->save(1,$label,$line,$nonce);
        verifyHistory($h->page(1,$version)['selected']['label']===$label);
        refuseHistory(fn()=>$h->save(1,$label.$letter,$line,$nonce));
    }
    foreach(['https://large.example.evil.com','https://large.example@evil.com','javascript:alert(1)'] as $bad)
        refuseHistory(fn()=>$h->save(1,'bad',json_encode(['keyword'=>'test','target'=>$bad]),$nonce));
    refuseHistory(fn()=>$h->save(1,'bad',"keyword,target\nTest,$url\nTest,$url/b",$nonce));
    foreach([[$f->other,0,'large.example'],[$f->user,1,'second.example'],[$f->user,0,'second.example']] as [$u,$p,$host])
        refuseHistory(fn()=>(new History($db,$f->tenant,$u,$f->projects[$p],$host))->page(1,$id));
    $answer=['system'=>'manual','model'=>'test','date'=>'2026-01-02','market'=>'US','language'=>'en','mode'=>'search',
        'prompt'=>'Bike?','text'=>'Large','version'=>1,'entities'=>['large.example'],'commercial'=>true,'recommended'=>true,'links'=>[$url]];
    $h->save(2,'check',json_encode([$answer]),$nonce);
    $h->schedule(7);
    $db->exec("UPDATE research_history SET due_at=UTC_TIMESTAMP() WHERE tenant_id=$f->tenant AND kind=3");
    verifyHistory(History::tick($db)==='CHECKED'&&History::tick($db)==='IDLE');
    $check=json_decode($h->page(2)['checks'][0]['payload'],true);
    verifyHistory($check['metrics'][0]['citations']===[1,1]);
    $db->exec("UPDATE research_history SET due_at=UTC_TIMESTAMP() WHERE tenant_id=$f->tenant AND kind=3");
    verifyHistory(History::tick($db)==='NO_DATA');
    $h->schedule(0);
    verifyHistory(!$h->page(2)['next']);
    $s=new AIVisiory\Research\Study('large.example');
    foreach($s::TYPES as $type=>$label){
        $rows=$s->examples($type);
        if($type===12){
            $rows[0]['quality']='PARTIAL, THRESHOLDED';
            $rows[0]['events']=0.125;
        }
        $v=$h->saveStudy($type,'version',$rows);
        verifyHistory($v===$h->saveStudy($type,'version',$rows));
        $copy=$h->studyPage($type,$v,0)['selected'];
        verifyHistory(count($copy['rows'])===2);
        if($type===12)verifyHistory($copy['rows'][0]['quality']==='PARTIAL, THRESHOLDED'&&$copy['rows'][0]['events']===0.125);
        $s->run($type,$copy['rows']);
        refuseHistory(fn()=>$h->studyPage($type===10?11:10,$v,0));
        $peer=new History($db,$f->tenant,$f->other,$f->projects[0],'large.example');
        refuseHistory(fn()=>$peer->studyPage($type,$v,0));
        if($type===16){
            $plan=$h->saveStudy(16,'earlier forecast',[$rows[1]]);
            $actual=$h->saveStudy(16,'completed',[array_replace($rows[1],['actual'=>800,'complete'=>true])]);
            $pair=$h->studyPage(16,$actual,0,$plan);
            verifyHistory($pair['plan']['label']==='earlier forecast' && $pair['selected']['label']==='completed');
            refuseHistory(fn()=>$h->studyPage(16,$actual,0,$actual));
            refuseHistory(fn()=>$h->studyPage(16,$plan,0,$actual));
            refuseHistory(fn()=>$h->studyPage(16,$actual,0,$id));
            refuseHistory(fn()=>$peer->studyPage(16,$actual,0,$plan));
        }
        if($type===10){
            $more=$h->saveStudy(10,'new',[$rows[0],array_replace($rows[0],['query'=>'coffee 2'])],$v);
            $new=$h->studyPage(10,$more,0)['selected'];
            verifyHistory(count($new['rows'])===3&&$new['duplicates']===1);
        }
        if(in_array($type,[11,13,14],true)){
            $h->subscribe($type,1);
            verifyHistory(History::tick($db)==='CHECKED'&&History::tick($db)==='IDLE');
            $h->subscribe($type,1);
            verifyHistory(History::tick($db)==='CHECKED');
            verifyHistory(count($h->studyPage($type,0,0)['alerts'])===1);
            $h->subscribe($type,0);
            verifyHistory(!$h->studyPage($type,0,0)['due']);
        }
    }
    $rows=$s->examples(13);
    $rows[1]['code']=503;
    $h->saveStudy(13,'temporary',$rows);
    $h->subscribe(13,7);
    verifyHistory(History::tick($db)==='CHECKED');
    $state=$h->studyPage(13,0,0);
    $retry=json_decode($state['alerts'][0]['payload'],true)['metrics'][0];
    verifyHistory($retry['retry']===1&&strtotime($state['due'].' UTC')-time()<=901);
    $h->subscribe(13,0);
    $h->subscribe(11,1);
    $h->schedule(14);
    $db->exec("UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=$f->tenant AND user_id=$f->user");
    refuseHistory(fn()=>$h->page(1));
    refuseHistory(fn()=>$h->studyPage(13,0,0));
    refuseHistory(fn()=>$h->saveStudy(13,'revoked',$rows));
    verifyHistory(History::tick($db)==='REVOKED');
    verifyHistory(History::tick($db)==='REVOKED');
    echo "PASS scoped history, imports, replay, GEO scheduling, isolation and revocation\n";
}finally{$f->cleanup();}
