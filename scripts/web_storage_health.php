<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Operations/WebTemporaryStorageHealth.php';
require_once __DIR__.'/../src/Operations/StorageAlert.php';
try{
 if($argc>2||($argc===2&&!str_starts_with($argv[1],'--alerts=')))throw new InvalidArgumentException('INVALID_ARGUMENTS');
 $sample=AIVisiory\Operations\WebTemporaryStorageHealth::inspect();
 if($argc===2)$sample['alert']=AIVisiory\Operations\StorageAlert::record(substr($argv[1],9),$sample);
 echo json_encode($sample,JSON_UNESCAPED_SLASHES).PHP_EOL;
 exit($sample['requires_attention']?1:0);
}catch(Throwable $e){echo json_encode(['state'=>'UNKNOWN','requires_attention'=>true,'alert_error'=>'LOCAL_STORAGE_ALERT_UNAVAILABLE']).PHP_EOL;exit(2);}
