<?php
declare(strict_types=1);
use AIVisiory\Infrastructure\Db;
use AIVisiory\Finance\{OperatorWalletActions as Action,OperatorWalletQuery as Query,WalletIntegrityAudit as Integrity,
    WalletReservationRepository as Wallet,WalletReadRepository as Statement,WalletTopUpRepository as TopUp,TopUpGateway};
use AIVisiory\Platform\OperationsReadModel as Report;

if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||!str_contains((string)getenv('AIVISIORY_DSN'),';dbname=aivisiory_integration_test;'))exit(77);
require_once __DIR__.'/../../src/Db.php';
require_once __DIR__.'/../../src/Platform/OperationsReadModel.php';
foreach(['OperatorWalletActions','OperatorWalletQuery','WalletIntegrityAudit','WalletReservationRepository',
         'WalletReadRepository','WalletTopUpRepository'] as $class)require_once __DIR__.'/../../src/Finance/'.$class.'.php';

function balanceCheck(bool $ok,string $label):void {
    if(!$ok)throw new RuntimeException($label);
}
function expectRefusal(callable $call,string $message):void {
    try{$call();}catch(RuntimeException|DomainException $e){
        balanceCheck($e->getMessage()===$message,'unexpected refusal '.$e->getMessage());
        return;
    }
    throw new LogicException('expected '.$message);
}
$db=Db::connect();
$tag=bin2hex(random_bytes(12));
$user=$wallet=0;
$admins=[];
try {
    foreach(['owner','operator','auditor'] as $role){
        $db->prepare('INSERT INTO platform_administrators(email,password_hash,totp_secret_ciphertext,role) VALUES(?,?,?,?)')
           ->execute([$role.$tag.'@example.invalid','unused','unused',$role]);
        $admins[$role]=(int)$db->lastInsertId();
    }
    $db->prepare('INSERT INTO users(email) VALUES(?)')->execute([$tag.'@example.invalid']);
    $user=(int)$db->lastInsertId();
    $intent=TopUp::create($db,$user,5000,'test-'.$tag);
    $wallet=(int)$db->query("SELECT id FROM wallet_accounts WHERE user_id=$user")->fetchColumn();
    TopUp::attachOrder($db,$user,$intent['id'],'ORDER_'.$tag);
    $gateway=new class implements TopUpGateway {
        public function capturedPayment(string $orderId):array {
            return ['order_id'=>$orderId,'capture_id'=>'DEMO_'.$orderId,'status'=>'COMPLETED','currency'=>'USD','amount_cents'=>5000];
        }
    };
    TopUp::complete($db,$user,$intent['id'],$gateway);
    balanceCheck(TopUp::complete($db,$user,$intent['id'],$gateway)['replayed'],'duplicate deposit');
    $reserve=static function(int $amount)use($db,$user):int {
        $quote=['currency'=>'USD','service_id'=>'seo_audit','client_price_cents'=>$amount,'price_status'=>'ESTIMATE_VERIFIED_INPUTS'];
        return Wallet::reserve($db,$user,'seo_audit',bin2hex(random_bytes(16)),$amount,$quote)['operation_id'];
    };
    $op=$reserve(1000);
    Wallet::start($db,$user,$op);
    Wallet::settle($db,$user,$op,600);
    $hold=$reserve(300);
    for($i=0;$i<10;$i++)Wallet::cancel($db,$user,$reserve(100));
    $key=bin2hex(random_bytes(16));
    $refund=static fn($role,$cents,$request)=>Action::refund($db,$admins[$role],$op,$cents,$request,'Test internal credit');
    expectRefusal(fn()=>$refund('auditor',125,$key),'FORBIDDEN');
    expectRefusal(fn()=>Report::load($db,'billing',[],$admins['operator']),'FORBIDDEN');
    balanceCheck(!$refund('operator',125,$key)['replayed'],'first credit');
    balanceCheck($refund('operator',125,$key)['replayed'],'redispatch');
    expectRefusal(fn()=>$refund('operator',130,$key),'OPERATOR_REPLAY_CONFLICT');
    $check=static function(int $credited,int $reserved,int $actions)use($db,$user,$wallet,$op,$admins):void {
        $expected=5000-600+$credited-$reserved;
        $snapshot=Integrity::inspect($db,$wallet);
        balanceCheck($snapshot['ok']&&$snapshot['ledger_available_cents']===$expected,'ledger mismatch');
        $cursor=0;
        $rows=[];
        do{
            $statement=Statement::read($db,$user,$cursor);
            balanceCheck($statement['available_cents']===$expected&&$statement['reserved_cents']===$reserved,'wallet mismatch');
            balanceCheck(count($statement['topups'])===1&&(int)$statement['topups'][0]['amount_cents']===5000,'deposit mismatch');
            foreach($statement['rows'] as $row){
                balanceCheck(!isset($rows[$row['id']]),'duplicate statement entry');
                $rows[$row['id']]=$row;
            }
            $cursor=$statement['next'];
        }while($cursor);
        balanceCheck(count($rows)>20&&array_sum(array_column($rows,'available_delta_cents'))===$expected,'statement total');
        balanceCheck(array_sum(array_column($rows,'reserved_delta_cents'))===$reserved,'statement reserve');
        $detail=Query::detail($db,$admins['auditor'],$op);
        balanceCheck((int)$detail['charged_cents']===600&&(int)$detail['refunded_cents']===$credited,'operation amounts');
        $audit=Query::audit($db,$admins['auditor'],$op,[]);
        balanceCheck($audit['total']===$actions&&array_sum(array_column($audit['items'],'amount_cents'))===$credited,'audit total');
        $section=Report::load($db,'billing',['q'=>(string)$wallet])[0];
        $match=array_values(array_filter($section['rows'],fn($row)=>(int)$row['wallet_id']===$wallet));
        balanceCheck(count($match)===1,'report selection');
        foreach(['user_id'=>$user,'available_cents'=>$expected,'reserved_cents'=>$reserved,'operation_count'=>12,
                 'charged_cents'=>600,'refunded_cents'=>$credited,'net_charged_cents'=>600-$credited] as $field=>$value){
            balanceCheck(in_array($field,$section['columns'],true)&&isset($match[0][$field])&&(int)$match[0][$field]===$value,'report '.$field);
        }
    };
    $check(125,300,1);
    expectRefusal(fn()=>$refund('owner',476,bin2hex(random_bytes(16))),'REFUND_EXCEEDS_CHARGE');
    $refund('owner',475,bin2hex(random_bytes(16)));
    Wallet::cancel($db,$user,$hold);
    $check(600,0,2);
    $db->exec("UPDATE wallet_accounts SET available_cents=available_cents+1 WHERE id=$wallet");
    balanceCheck(in_array('WALLET_AVAILABLE_TOTAL_MISMATCH',Integrity::inspect($db,$wallet)['issues'],true),'undetected cent');
    echo "PASS two wallet statements, owner/operator/auditor, gross, credit, net, replay, reserve, cap and one-cent drift\n";
}finally{
    if($db->inTransaction())$db->rollBack();
    foreach($admins as $id)$db->prepare('DELETE FROM operator_wallet_actions WHERE admin_id=?')->execute([$id]);
    if($wallet){
        foreach(['wallet_ledger','wallet_topups','billable_operations'] as $table)$db->prepare("DELETE FROM $table WHERE wallet_id=?")->execute([$wallet]);
        $db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$wallet]);
    }
    if($user)$db->prepare('DELETE FROM users WHERE id=?')->execute([$user]);
    foreach($admins as $id)$db->prepare('DELETE FROM platform_administrators WHERE id=?')->execute([$id]);
}
