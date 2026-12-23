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
    $jobs=[];
    foreach([$valid,['url'=>'https://large.example/'],$valid] as $input){
        $id='internal-'.bin2hex(random_bytes(12));
        MySqlOfflineJobRepository::create($db,$u,$p,OfflineJobLifecycle::create($id,'content_gaps'));
        OfflineJobQueue::enqueue($db,$u,$p,$id,$input);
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
    echo "PASS interrupted input between two successful jobs, durable results and no worker replay\n";
}finally{
    foreach(['offline_analysis_job_results','offline_analysis_job_inputs','offline_analysis_jobs'] as $table)
        $db->prepare("DELETE FROM $table WHERE user_id=? AND project_id=?")->execute([$u,$p]);
    $f->cleanup();
}
