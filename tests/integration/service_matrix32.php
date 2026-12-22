<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Store,View};
use AIVisiory\Infrastructure\Db;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../support/ServiceCases32.php';
require_once __DIR__.'/../../src/ServiceWorkbench/ServiceJourney.php';
use AIVisiory\ServiceWorkbench\ServiceJourney;
function verify32(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function denied32(callable $op,string $reason):void{
    try{$op();}catch(Throwable $e){if($e->getMessage()===$reason)return;throw $e;}
    throw new RuntimeException("Expected $reason");
}
$cases=cases32();
foreach(['en','ru','ua'] as $lang){
    $f=new LargeDatasetFixture();
    $db=$f->db;
    $reader=Db::connect();
    $triggerCreated=false;
    $t=$f->tenant;$u=$f->user;[$p,$second]=$f->projects;
    try{
        $url='https://example.org/page';
        $db->prepare('UPDATE projects SET hostname=? WHERE id=? AND tenant_id=?')->execute(['example.org',$p,$t]);
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')->execute([$t,$p,$url,hash('sha256',$url,true)]);
        $urlId=(int)$db->lastInsertId();
        $baseline=Store::save($db,$t,$u,$p,'page_seo',$cases['page_seo/base'],bin2hex(random_bytes(16)),$lang,$urlId)['report_id'];
        if($lang==='en'){
            $db->exec('SET SESSION innodb_lock_wait_timeout=1');
            $db->exec("CREATE TRIGGER ci_abort32 AFTER INSERT ON service_runs FOR EACH ROW
                BEGIN IF @reject32=1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test32_rollback'; END IF; END");
            $triggerCreated=true;
        }
        foreach($cases as $name=>$data){
            echo "CASE $lang $name\n";
            $id=explode('/',$name)[0];
            if(in_array($id,['reports','seo_copilot','fix_verification'],true))$data['report_id']=$baseline;
            $key=bin2hex(random_bytes(16));
            $save=static fn($locale)=>Store::save($db,$t,$u,$p,$id,$data,$key,$locale,$urlId);
            if($lang==='en'){
                // A session-local flag reaches the trigger only on this disposable connection.
                $db->exec('SET @reject32=1');
                try{
                    $save($lang);
                    throw new RuntimeException('uncommitted report escaped');
                }catch(PDOException $e){
                    verify32($e->getCode()==='45000'&&str_contains($e->getMessage(),'test32_rollback'),'injected failure');
                }finally{$db->exec('SET @reject32=NULL');}
                verify32(!$db->inTransaction(),'write failure left transaction open');
                // Another request already holds the project membership lock.
                $reader->beginTransaction();
                try{
                    \AIVisiory\Security\Security::lockProjectAccess($reader,$t,$u,$p,activeOnly:true);
                    try{
                        $save($lang);
                        throw new RuntimeException('unexpected write under contention');
                    }catch(PDOException $e){
                        verify32(($e->errorInfo[1]??null)===1205,'expected InnoDB timeout');
                    }
                }finally{$reader->rollBack();}
                verify32(!$db->inTransaction(),'lock timeout left transaction open');
                $q=$reader->prepare('SELECT COUNT(*) FROM service_runs WHERE tenant_id=? AND project_id=? AND request_key=?');
                $q->execute([$t,$p,$key]);
                verify32((int)$q->fetchColumn()===0,'partial report after aborted write');
                echo "PASS rollback and contention $name\n";
            }
            $report=$save($lang);
            $rid=$report['report_id'];
            verify32(!$report['replayed']&&$rid!==$baseline,'new report');
            $get=static fn()=>Store::get($reader,$t,$u,$p,$rid);
            $history=static fn()=>Store::page($reader,$t,$u,$p,1,$id,'all','newest',(string)$rid);
            $stored=$get();
            $guided=ServiceJourney::read($reader,$t,$u,$p,$rid,$lang);
            verify32($guided['result']===$stored['result'],'immutable source');
            if(ServiceJourney::group($id)){
                verify32(!empty($guided['journey']['action'])&&!empty($guided['journey']['tip']),'journey '.$name);
                if($id==='page_seo'&&$name==='page_seo/base'){
                    verify32($guided['journey']['previous']===$baseline,'previous report');
                    verify32(!empty($guided['journey']['changes']),'page comparison');
                }
            }
            if(str_ends_with($name,'/numeric')){
                $words=array_column($stored['result']['detail']['gap_evidence'],'keyword');
                verify32($words===['0','07','123','7'],'numeric keyword type or order lost');
            }
            verify32($stored['result']['service']===$id&&$stored['result']['status']==='PARTIAL'&&(int)$stored['url_id']===$urlId,'persisted');
            verify32(trim(strip_tags(View::render($stored,$lang)))!=='','render');
            $again=$save($lang);
            verify32($again['replayed']&&$again['report_id']===$rid,'replay');
            denied32(fn()=>$save($lang==='ru'?'en':'ru'),'IDEMPOTENCY_CONFLICT');
            $page=$history();
            verify32($page['total']===1&&(int)$page['items'][0]['id']===$rid,'history');
            foreach([[$u,$second],[$f->other,$p]] as [$who,$project]){
                denied32(fn()=>Store::get($reader,$t,$who,$project,$rid),'LOCAL_REPORT_NOT_FOUND');
                verify32(Store::page($reader,$t,$who,$project,1,$id)['total']===0,'history leak');
            }
            denied32(fn()=>Store::get($reader,$t+1000000,$u,$p,$rid),'FORBIDDEN');
            foreach(['project_memberships','tenant_memberships'] as $table){
                $condition='tenant_id=? AND user_id=?'.($table==='project_memberships'?' AND project_id=?':'');
                $params=$table==='project_memberships'?[$t,$u,$p]:[$t,$u];
                $db->prepare("UPDATE $table SET revoked_at=UTC_TIMESTAMP() WHERE $condition")->execute($params);
                denied32($get,'FORBIDDEN');
                denied32($history,'FORBIDDEN');
                denied32(fn()=>$save($lang),'FORBIDDEN');
                $db->prepare("UPDATE $table SET revoked_at=NULL WHERE $condition")->execute($params);
                verify32($get()===$stored,'changed report after restore');
            }
            echo "PASS persistence $lang $name\n";
        }
        verify32(Store::page($reader,$t,$u,$p)['total']===count($cases)+1,'duplicate row');
        $ids=[];
        for($i=1;$i<=ceil((count($cases)+1)/20);$i++){
            foreach(Store::page($reader,$t,$u,$p,$i)['items'] as $row)$ids[]=(int)$row['id'];
        }
        verify32(count(array_unique($ids))===count($cases)+1&&end($ids)===$baseline,'history gaps');
        // Exhaust the 60-per-10-minute budget without altering timestamps.
        for($n=count($cases)+1;$n<60;$n++){
            $lastKey=bin2hex(random_bytes(16));
            $last=Store::save($db,$t,$u,$p,'history',[],$lastKey,$lang,$urlId);
        }
        denied32(fn()=>Store::save($db,$t,$u,$p,'history',[],bin2hex(random_bytes(16)),$lang,$urlId),'LOCAL_ANALYSIS_RATE_LIMIT');
        $repeat=Store::save($db,$t,$u,$p,'history',[],$lastKey,$lang,$urlId);
        verify32($repeat['replayed']&&$repeat['report_id']===$last['report_id']&&Store::page($reader,$t,$u,$p)['total']===60,'rate boundary');
        echo "PASS $lang 60 accepted, 61 rejected, replay preserved\n";
    }finally{
        if($db->inTransaction())$db->rollBack();
        if($triggerCreated)$db->exec("DROP TRIGGER ci_abort32");
        foreach(['service_alerts','service_monitor_rules','service_runs','project_urls'] as $table)
            $db->prepare("DELETE FROM $table WHERE tenant_id=? AND project_id=?")->execute([$t,$p]);
        $f->cleanup();
    }
}
