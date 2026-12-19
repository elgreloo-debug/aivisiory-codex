<?php
declare(strict_types=1);
use AIVisiory\Finance\{WalletRefund as Refund, WalletReservationRepository as Wallet};
require_once __DIR__.'/../../src/Finance/WalletReservationRepository.php';
require_once __DIR__.'/../../src/Finance/WalletRefund.php';
$dsn=(string)getenv('AIVISIORY_DSN');
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||!str_starts_with($dsn,'mysql:')||!str_contains($dsn,';dbname=aivisiory_integration_test;')) exit(77);
function assertRefund(bool $ok,string $why):void { if (!$ok) throw new RuntimeException($why); }
$connect=static fn()=>new PDO($dsn,getenv('AIVISIORY_DB_USER'),getenv('AIVISIORY_DB_PASSWORD'),
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$a=$connect();
$b=$connect();
$b->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
$uid=random_int(100000000,2000000000);
$key=bin2hex(random_bytes(16));
$a->prepare("INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',5000)")->execute([$uid]);
$wid=(int)$a->lastInsertId();
try {
    $quote=['currency'=>'USD','service_id'=>'seo_audit','client_price_cents'=>1000,'price_status'=>'ESTIMATE_VERIFIED_INPUTS'];
    $op=Wallet::reserve($a,$uid,'seo_audit',$key,1000,$quote)['operation_id'];
    Wallet::start($a,$uid,$op);
    Wallet::settle($a,$uid,$op,600);
    // B has already read the operation owner when A commits a partial credit.
    $snapshot=static function()use($b,$op,$wid){
        $b->beginTransaction();
        assertRefund((int)$b->query("SELECT wallet_id FROM billable_operations WHERE id=$op")->fetchColumn()===$wid,'operation missing');
    };
    $snapshot();
    Refund::credit($a,$uid,$op,400,$key);
    try {
        Refund::creditInTransaction($b,$uid,$op,201,bin2hex(random_bytes(16)));
        throw new RuntimeException('second refund exceeds charge by one cent');
    } catch (DomainException $e) {
        assertRefund($e->getMessage()==='REFUND_EXCEEDS_CHARGE','wrong cap failure');
    }
    $b->rollBack();
    $snapshot();
    $second=bin2hex(random_bytes(16));
    Refund::credit($a,$uid,$op,200,$second);
    assertRefund(Refund::creditInTransaction($b,$uid,$op,200,$second)['replayed'],'missing replay');
    $b->commit();
    try {
        Refund::credit($b,$uid,$op,199,$second);
        throw new RuntimeException('changed replay accepted');
    } catch (DomainException $e) {
        assertRefund($e->getMessage()==='REFUND_REPLAY_CONFLICT','wrong conflict');
    }
    $totals=$a->query("SELECT COUNT(*),SUM(available_delta_cents) FROM wallet_ledger WHERE wallet_id=$wid AND event_type='REFUND'")->fetch(PDO::FETCH_NUM);
    assertRefund(array_map('intval',$totals)===[2,600],'refund ledger changed');
    assertRefund((int)$a->query("SELECT available_cents FROM wallet_accounts WHERE id=$wid")->fetchColumn()===5000,'balance changed');
    echo "PASS refund snapshot cap, exact remainder, replay, conflict and ledger\n";
} finally {
    if ($b->inTransaction()) $b->rollBack();
    foreach(['wallet_ledger','billable_operations'] as $table)$a->exec("DELETE FROM $table WHERE wallet_id=$wid");
    $a->exec("DELETE FROM wallet_accounts WHERE id=$wid");
}
