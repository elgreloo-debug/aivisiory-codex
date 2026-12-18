<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../../src/ServiceWorkbench/GroqExecutionPresentation.php';
use AIVisiory\ServiceWorkbench\{Store,View,Pdf};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
if(getenv('AIVISIORY_ENV')!=='test')exit(77);
require_once __DIR__.'/../backlink_integrity.php';
require_once __DIR__.'/../backlink_chain.php';
$f=new LargeDatasetFixture();$db=$f->db;$p=$f->projects[0];$ids=[];
try{
    $save=static fn($data,$key)=>Store::save($db,$f->tenant,$f->user,$p,'backlinks',$data+['_input_origin'=>'USER_IMPORTED'],$key);
    $cases=linkCases()+historyCases()+qualityCases()+patternCases()+publicationCases()+chainCases();
    verifyLink(count($cases)===21,"case identifier collision");
    $input=$cases['mixed'][0];$row=$input['rows'][0];
    foreach([[$row,$row],[['nofollow'=>'false']+$row],[['target_url'=>'https://wrong.example/']+$row],
        [['source_topic'=>[]]+$row],[$row,['target_topic'=>'cars']+$input['rows'][1]]] as $bad){
        try{$save(['rows'=>$bad]+$input,bin2hex(random_bytes(16)));throw new LogicException('invalid persisted');}
        catch(InvalidArgumentException $expected){}
    }
    foreach($cases as $name=>$case){
        $key=bin2hex(random_bytes(16));$saved=$save($case[0],$key);
        $again=$save($case[0],$key);
        verifyLink($again['replayed']&&$saved['report_id']===$again['report_id']&&!in_array($saved['report_id'],$ids,true),'replay');
        $ids[$name]=$saved['report_id'];
    }
    $count=$db->prepare('SELECT COUNT(*) FROM service_runs WHERE project_id=?');$count->execute([$p]);
    verifyLink((int)$count->fetchColumn()===count($cases),'unexpected writes');
    foreach($ids as $name=>$id){
        $saved=Store::get($db,$f->tenant,$f->user,$p,$id);
        if(isset(chainCases()[$name]))checkSavedChain($saved,$cases[$name]);
        elseif(isset(publicationCases()[$name]))verifyPublications($saved,$cases[$name]);
        elseif(isset(patternCases()[$name]))checkPatternLinks($saved,$cases[$name]);
        elseif(isset(qualityCases()[$name]))checkQualityLinks($saved,$cases[$name]);
        elseif(isset(historyCases()[$name]))checkHistoryLinks($saved,$cases[$name]);
        else checkTopics($saved,$cases[$name]);
        try{Store::get($db,$f->tenant,$f->user,$f->projects[1],$id);throw new LogicException('project isolation');}
        catch(RuntimeException $error){verifyLink(in_array($error->getMessage(),['FORBIDDEN','LOCAL_REPORT_NOT_FOUND'],true),$error->getMessage());}
    }
    $big=largeBacklinks();$key=bin2hex(random_bytes(16));
    $id=$save($big,$key)['report_id'];
    verifyLink($save($big,$key)['report_id']===$id,'large replay');
    $stored=Store::get($db,$f->tenant,$f->user,$p,$id);
    $ids['large']=$id;
    verifyLink(count($stored['result']['detail']['links'])===1000&&
        $stored['result']['detail']['links'][999]['anchor']===$big['rows'][999]['anchor'],'large truncation');
    verifyLink(str_starts_with(Pdf::render($stored,'ru'),'%PDF-'),'large PDF');
    try{$save(['complete'=>false]+$big,bin2hex(random_bytes(16)));throw new LogicException('conflict saved');}
    catch(InvalidArgumentException $e){verifyLink($e->getMessage()==='INVALID_SOURCE_CONTEXT','conflicting metadata');}
    $count->execute([$p]);
    verifyLink((int)$count->fetchColumn()===count($ids),'duplicate or invalid write');
    echo "PASS MySQL 1000 unique long anchors, replay, reload, PDF and rollback on conflicting coverage\n";
    $db->prepare('UPDATE project_memberships SET revoked_at=UTC_TIMESTAMP() WHERE project_id=? AND user_id=?')->execute([$p,$f->user]);
    foreach($ids as $id){
        try{Store::get($db,$f->tenant,$f->user,$p,$id);throw new LogicException('revoked access');}
        catch(RuntimeException $error){verifyLink($error->getMessage()==='FORBIDDEN','revocation');}
    }
    echo "PASS MySQL 21 reports, 21 retries, 5 invalid inputs, 63 HTML and PDF pairs, project isolation and revocation\n";
}finally{
    $db->prepare('DELETE FROM service_runs WHERE project_id=?')->execute([$p]);$f->cleanup();
}
