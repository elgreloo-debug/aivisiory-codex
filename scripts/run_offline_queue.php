<?php
declare(strict_types=1);
/** Trusted CLI-only bounded offline queue drain. Explicit tenant scope, never charges wallet. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Services/OfflineJobBatchWorker.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Services\OfflineJobBatchWorker;
use AIVisiory\Services\OfflineServiceGateway;
if($argc<3||$argc>4||!ctype_digit($argv[1])||!ctype_digit($argv[2])||($argc===4&&!ctype_digit($argv[3]))){fwrite(STDERR,"Usage: php scripts/run_offline_queue.php USER_ID PROJECT_ID [LIMIT<=50]\n");exit(2);}
$userId=(int)$argv[1];$projectId=(int)$argv[2];$limit=$argc===4?(int)$argv[3]:10;
try{
 OfflineJobBatchWorker::validateLimit($limit);
 if($userId<1||$projectId<1)throw new InvalidArgumentException('INVALID_SCOPE');
 $db=Db::connect();$gateway=new OfflineServiceGateway(__DIR__.'/../config/services.json');
 $out=OfflineJobBatchWorker::drain($db,$gateway,$userId,$projectId,$limit);
 echo json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
 exit($out['failed_or_unresolved']===0?0:1);
}catch(Throwable $e){fwrite(STDERR,"OFFLINE_QUEUE_FAILED\n");exit(1);}
