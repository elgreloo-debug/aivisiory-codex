<?php
declare(strict_types=1);
use AIVisiory\Infrastructure\Db;
use AIVisiory\Services\{OfflineJobBatchWorker as Worker,OfflineServiceGateway};
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
if($argc!==5||!ctype_digit($argv[1])||!ctype_digit($argv[2])||!ctype_digit($argv[4])
    ||!preg_match('~^/tmp/aivisiory-queue-soak-[a-f0-9]{12}\.stop$~D',$argv[3]))exit(64);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Services/OfflineJobBatchWorker.php';
$db=Db::connect();
if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
[$user,$project,$duration]=[(int)$argv[1],(int)$argv[2],(int)$argv[4]];
if($duration<60||$duration>900)exit(64);
$gateway=new OfflineServiceGateway(__DIR__.'/../../config/services.json');
$end=hrtime(true)+($duration+30)*1000000000;
$done=$unresolved=$skipped=0;
while(hrtime(true)<$end){
    $batch=Worker::drain($db,$gateway,$user,$project,4);
    $done+=$batch['succeeded'];
    $unresolved+=$batch['failed_or_unresolved'];
    $skipped+=$batch['skipped_concurrent'];
    if($unresolved>0)break;
    clearstatcache(true,$argv[3]);
    if(!$batch['scanned']&&is_file($argv[3]))break;
    if(!$batch['succeeded'])usleep(100000);
}
echo json_encode(['succeeded'=>$done,'unresolved'=>$unresolved,'skipped'=>$skipped,
    'peak_php_bytes'=>memory_get_peak_usage(true)],JSON_THROW_ON_ERROR)."\n";
if(!is_file($argv[3])||$unresolved>0)exit(1);
