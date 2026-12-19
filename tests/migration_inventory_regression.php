<?php
declare(strict_types=1);
require_once __DIR__.'/../src/MigrationInventory.php';
use AIVisiory\Infrastructure\MigrationInventory;
$files=glob(__DIR__.'/../sql/[0-9][0-9][0-9]_*.sql');
sort($files,SORT_STRING);
if(!MigrationInventory::matches($files))throw new RuntimeException('Expected current ordered files');
$renamed=$files;
$renamed[0]='001_replaced.sql';
$gap=$files;
array_splice($gap,32,0,['033_unreviewed.sql']);
foreach([array_slice($files,1),array_slice($files,0,-1),array_reverse($files),[...$files,$files[0]],$renamed,$gap,[...$files,'999_future.sql']] as $bad){
    if(MigrationInventory::matches($bad))throw new RuntimeException('Accepted altered inventory');
}
echo "PASS ordered SQL inventory and seven invalid variants\n";
