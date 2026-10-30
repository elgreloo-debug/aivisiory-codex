<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')exit(77);
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Finance/WalletReservationRepository.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Finance\WalletReservationRepository as Wallet;
if($argc!==5)exit(2);
[$script,$user,$key,$amount,$snapshotJson]=$argv;
try{$db=Db::connect();if((string)$db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
 $result=Wallet::reserve($db,(int)$user,'seo_audit',$key,(int)$amount,json_decode($snapshotJson,true,512,JSON_THROW_ON_ERROR));
 echo json_encode(['ok'=>true,'replayed'=>$result['replayed'],'operation_id'=>$result['operation_id']])."\n";
}catch(Throwable $e){echo json_encode(['ok'=>false,'error'=>$e->getMessage()])."\n";exit(1);}
