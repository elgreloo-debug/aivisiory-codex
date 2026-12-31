<?php
declare(strict_types=1);
use AIVisiory\Services\{OfflineJobBatchWorker,OfflineServiceGateway,OfflineJobQueue,OfflineJobLifecycle,MySqlOfflineJobRepository};
require_once 'tests/support/LargeDatasetFixture.php';
require_once 'src/Services/OfflineJobBatchWorker.php';
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test')exit(77);
$f=new LargeDatasetFixture();
$db=$f->db;$u=$f->user;$p=$f->projects[0];
$gateway=new OfflineServiceGateway('config/services.json');
$valid=['url'=>'https://large.example/','target_keywords'=>['one'],'competitors'=>[['url'=>'https://competitor.example/','keywords'=>['two']]]];
try{
    require_once 'src/Finance/ConfirmedJobReservation.php';
    require_once 'src/Security.php';
    $db->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',1000)")->execute([$u]);
    $wallet=(int)$db->lastInsertId();
    $secret=bin2hex(random_bytes(32));
    $quote=['service_id'=>'content_gaps','currency'=>'USD','price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','client_price_cents'=>15];
    foreach([false,true] as $linked){
    $jobs=[];
    foreach([$valid,['url'=>'https://large.example/'],$valid] as $input){
        $id='internal-'.bin2hex(random_bytes(12));
        MySqlOfflineJobRepository::create($db,$u,$p,OfflineJobLifecycle::create($id,'content_gaps'));
        OfflineJobQueue::enqueue($db,$u,$p,$id,$input);
        if($linked){
        $token=\AIVisiory\Finance\QuoteConfirmation::issue($u,$p,$id,$quote,time()+120,$secret);
        \AIVisiory\Finance\ConfirmedJobReservation::execute($db,$u,$p,$id,$quote,$token,time(),$secret,$f->tenant);
        }
        $jobs[]=$id;
    }
    $run=OfflineJobBatchWorker::drain($db,$gateway,$u,$p,3);
    if($run['succeeded']!==2||$run['failed_or_unresolved']!==1||$run['billable'])throw new RuntimeException('unexpected worker outcomes');
    if(OfflineJobBatchWorker::drain($db,$gateway,$u,$p,3)['scanned']!==0)throw new RuntimeException('batch replay');
    $read=$db->prepare('SELECT job_id,status FROM offline_analysis_jobs WHERE user_id=? AND project_id=?');
    $read->execute([$u,$p]);
    $states=$read->fetchAll(PDO::FETCH_KEY_PAIR);
    if(array_map(fn($job)=>$states[$job],$jobs)!==['SUCCEEDED','FAILED','SUCCEEDED'])throw new RuntimeException('job isolation');
    $read=$db->prepare('SELECT job_id FROM offline_analysis_job_results WHERE user_id=? AND project_id=?');
    $read->execute([$u,$p]);
    $results=$read->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array($jobs[0],$results,true)||!in_array($jobs[2],$results,true))throw new RuntimeException('result loss');
    if(!$linked)continue;
    foreach($jobs as $job){
        $again=\AIVisiory\Finance\OfflineJobRecovery::reconcile($db,$u,$p,$job);
        if($again['decision']!=='ALREADY_RELEASED')throw new RuntimeException('Unexpected debit');
    }
    $check=$db->prepare("SELECT available_cents,reserved_cents,(SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id=w.id AND event_type='RELEASE') FROM wallet_accounts w WHERE id=?");
    $check->execute([$wallet]);
    if(array_map('intval',$check->fetch(PDO::FETCH_NUM))!==[1000,0,3])throw new RuntimeException('Unreleased reservation');
    }
    // Classification contract only. Never persist synthetic proof of production approval.
    $complete=['service'=>'content_gaps','project_id'=>$p,'status'=>'COMPLETE','billing_status'=>'BILLABLE',
      'billing_eligible'=>true,'result_metadata'=>['billing_eligible'=>true,'verified_for_production'=>true]];
    $eligible=\AIVisiory\Finance\OfflineJobSettlement::eligible(...);
    if(!$eligible($complete,'content_gaps',$p))throw new RuntimeException('Complete contract rejected');
    foreach([['status'=>'PARTIAL'],['fixture_only'=>true],['billing_status'=>'NOT_BILLABLE'],['billing_eligible'=>false],
       ['service'=>'other'],['project_id'=>$p+1],['result_metadata'=>[]]] as $change)
        if($eligible($change+$complete,'content_gaps',$p))throw new RuntimeException('Incomplete contract accepted');
    echo "PASS free and reserved jobs, three releases, no duplicate charges or replay\n";
}finally{
    $db->prepare('DELETE FROM offline_job_billing_links WHERE user_id=?')->execute([$u]);
    if(isset($wallet)){
        foreach(['wallet_ledger','billable_operations'] as $table)$db->prepare("DELETE FROM $table WHERE wallet_id=?")->execute([$wallet]);
        $db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);
    }
    foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_jobs'] as $table)
        $db->prepare("DELETE FROM $table WHERE user_id=? AND project_id=?")->execute([$u,$p]);
    $f->cleanup();
}
