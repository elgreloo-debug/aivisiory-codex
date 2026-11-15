<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Operations/BackupArguments.php';
use AIVisiory\Operations\BackupArguments as A;
$n=0;foreach(['1'=>1,'7'=>7,'365'=>365] as $value=>$expected){if(A::keep((string)$value)!==$expected)throw new RuntimeException('valid rejected');$n++;}
foreach(['','0','-1','366','999','2junk','2.5','2e0',' 2','2 ','02',"2\n",str_repeat('9',100)] as $bad){try{A::keep($bad);throw new LogicException('invalid accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='INVALID_BACKUP_ROTATION')throw $e;$n++;}}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Strict CLI keep1..365,no implicit casts']).PHP_EOL;
