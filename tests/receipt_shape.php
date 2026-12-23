<?php
declare(strict_types=1);
use AIVisiory\Finance\PayPalOfflineContract as Contract;
require_once __DIR__.'/../src/Finance/PayPalOfflineContract.php';
$order=['id'=>'ORDER1234','status'=>'CREATED']+Contract::orderPayload(1,1000);
Contract::validateOrder($order,1,1000);
$order['purchase_units'][]=$order['purchase_units'][0];
$receipt=['id'=>'ORDER1234','status'=>'COMPLETED','purchase_units'=>[['payments'=>['captures'=>[[
    'id'=>'CAPTURE01','status'=>'COMPLETED','final_capture'=>true,'amount'=>['currency_code'=>'USD','value'=>'10.00']
]]]]]];
$check=fn($r)=>Contract::validateCapture($r,'ORDER1234',1000);
$check($receipt);
$multiple=$receipt;
$multiple['purchase_units'][]=$multiple['purchase_units'][0];
$receipt['purchase_units'][0]['payments']['captures'][0]['final_capture']=false;
foreach([fn()=>Contract::validateOrder($order,1,1000),fn()=>$check($multiple),fn()=>$check($receipt)] as $invalid){
    try{$invalid();throw new RuntimeException('Invalid payment accepted');}catch(DomainException){}
}
echo "PASS single unit, reject multi-unit and explicitly partial captures\n";
