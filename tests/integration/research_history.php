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
    $h->schedule(14);
    $db->exec("UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE tenant_id=$f->tenant AND user_id=$f->user");
    refuseHistory(fn()=>$h->page(1));
    verifyHistory(History::tick($db)==='REVOKED');
    echo "PASS scoped history, imports, replay, GEO scheduling, isolation and revocation\n";
}finally{$f->cleanup();}
