<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Finance/OfflineJobRecovery.php';
if($argc!==4||!ctype_digit($argv[1])||!ctype_digit($argv[2])||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$argv[3])){fwrite(STDERR,"Usage: php scripts/reconcile_offline_job.php USER PROJECT JOB\n");exit(2);}
try{echo json_encode(\AIVisiory\Finance\OfflineJobRecovery::reconcile(\AIVisiory\Infrastructure\Db::connect(),(int)$argv[1],(int)$argv[2],$argv[3]),JSON_THROW_ON_ERROR).PHP_EOL;}catch(Throwable $e){fwrite(STDERR,"RECONCILIATION_FAILED\n");exit(1);}
