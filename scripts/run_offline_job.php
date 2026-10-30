<?php
declare(strict_types=1);
/** Trusted local worker; reconciles only previously confirmed billing links. No external API calls. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Services/OfflineJobRunner.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Services\OfflineJobRunner;
use AIVisiory\Services\OfflineServiceGateway;
if($argc!==4 || !ctype_digit($argv[1]) || !ctype_digit($argv[2]) || (int)$argv[1]<1 || (int)$argv[2]<1 || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$argv[3])){
 fwrite(STDERR,"Usage: php scripts/run_offline_job.php USER_ID PROJECT_ID JOB_ID\n");exit(2);
}
try{
 $db=Db::connect();
 $gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
 $out=OfflineJobRunner::runQueued($db,$gateway,(int)$argv[1],(int)$argv[2],$argv[3]);
 require_once __DIR__.'/../src/Finance/OfflineJobPostRun.php';
 $out['billing']=\AIVisiory\Finance\OfflineJobPostRun::afterRun($db,(int)$argv[1],(int)$argv[2],$argv[3],$out['status']);
 echo json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
 exit($out['status']==='SUCCEEDED'?0:1);
}catch(Throwable $e){
 fwrite(STDERR,"OFFLINE_JOB_FAILED\n");exit(1);
}
