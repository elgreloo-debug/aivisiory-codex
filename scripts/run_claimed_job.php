<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';require_once __DIR__.'/../src/Services/OfflineJobRunner.php';
$reportConnection=$argc===5&&$argv[4]==='--report-connection';
if((!$reportConnection&&$argc!==4)||!ctype_digit($argv[1])||!ctype_digit($argv[2])||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$argv[3]))exit(2);
try{$db=\AIVisiory\Infrastructure\Db::connect();if($reportConnection){echo 'AIVISIORY_CHILD_DB '.$db->query('SELECT CONNECTION_ID()')->fetchColumn()."\n";flush();}$input=\AIVisiory\Services\OfflineJobQueue::readInput($db,(int)$argv[1],(int)$argv[2],$argv[3]);$gateway=new \AIVisiory\Services\OfflineServiceGateway(__DIR__.'/../config/services.json');$out=\AIVisiory\Services\OfflineJobRunner::runStored($db,$gateway,(int)$argv[1],(int)$argv[2],$argv[3],$input);exit($out['status']==='SUCCEEDED'?0:1);}catch(Throwable $e){exit(1);}
