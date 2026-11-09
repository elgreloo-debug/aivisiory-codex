<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/Db.php';require_once __DIR__.'/../../src/Services/OfflineJobRunner.php';require_once __DIR__.'/../../src/Services/OfflineJobCancellation.php';
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_contains((string)getenv('AIVISIORY_DSN'),'dbname=aivisiory_integration_test;'))exit(77);
[$script,$mode,$user,$project,$job]=$argv;$db=AIVisiory\Infrastructure\Db::connect();$user=(int)$user;$project=(int)$project;
if($mode==='exit')exit(22);
if($mode==='claim-hold'){AIVisiory\Services\OfflineJobQueue::claim($db,$user,$project,$job);echo "CLAIMED\n";flush();fgets(STDIN);exit;}
if($mode==='complete-exit'){$g=new AIVisiory\Services\OfflineServiceGateway('config/services.json');AIVisiory\Services\OfflineJobRunner::runStored($db,$g,$user,$project,$job,AIVisiory\Services\OfflineJobQueue::readInput($db,$user,$project,$job));exit(24);}
if($mode==='idle'){usleep(3000000);exit;}
if(in_array($mode,['claim-once','cancel-once'],true)){echo "READY\n";flush();fgets(STDIN);try{if($mode==='claim-once')AIVisiory\Services\OfflineJobQueue::claim($db,$user,$project,$job);else AIVisiory\Services\OfflineJobCancellation::cancel($db,$user,$project,$job);echo "WON\n";}catch(DomainException $e){echo "LOST\n";}exit;}
exit(2);
