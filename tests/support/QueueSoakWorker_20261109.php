<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Services/OfflineJobBatchWorker.php';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
[$script,$user,$project,$stop,$duration]=$argv;
if(!preg_match('~^/tmp/aivisiory-queue-soak-[a-f0-9]{12}\.stop$~D',$stop)||!ctype_digit($user)||!ctype_digit($project))exit(2);
$db=AIVisiory\Infrastructure\Db::connect();$gateway=new AIVisiory\Services\OfflineServiceGateway('config/services.json');$end=microtime(true)+(int)$duration+60;$totals=['succeeded'=>0,'skipped'=>0,'unresolved'=>0,'batches'=>0];
while(microtime(true)<$end){
 $r=AIVisiory\Services\OfflineJobBatchWorker::drain($db,$gateway,(int)$user,(int)$project,4);$totals['succeeded']+=$r['succeeded'];$totals['skipped']+=$r['skipped_concurrent'];$totals['unresolved']+=$r['failed_or_unresolved'];$totals['batches']++;
 if($r['scanned']===0){if(is_file($stop))break;usleep(50000);}
}
$totals['php_peak_bytes']=memory_get_peak_usage(true);echo json_encode($totals,JSON_THROW_ON_ERROR).PHP_EOL;exit($totals['unresolved']===0?0:1);
