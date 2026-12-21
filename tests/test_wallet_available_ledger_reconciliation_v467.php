<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletIntegrityAudit;
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
 ||!str_starts_with((string)getenv('AIVISIORY_DSN'),'mysql:')){
 fwrite(STDERR,"SKIP: disposable MySQL required\n");exit(77);
}
$db=new PDO(getenv('AIVISIORY_DSN'),getenv('AIVISIORY_DB_USER'),getenv('AIVISIORY_DB_PASSWORD'),[
 PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
]);
if($db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')exit(77);
// Temporary tables shadow the application's tables only for this connection.
$db->exec('CREATE TEMPORARY TABLE wallet_accounts(id BIGINT PRIMARY KEY,available_cents BIGINT NOT NULL,reserved_cents BIGINT NOT NULL)');
$db->exec('CREATE TEMPORARY TABLE billable_operations(id BIGINT PRIMARY KEY,wallet_id BIGINT,state TEXT,quote_cents BIGINT,reserved_cents BIGINT,charged_cents BIGINT)');
$db->exec('CREATE TEMPORARY TABLE wallet_ledger(id BIGINT PRIMARY KEY,wallet_id BIGINT,operation_id BIGINT,event_key TEXT,event_type TEXT,available_delta_cents BIGINT,reserved_delta_cents BIGINT,external_reference TEXT)');
$db->exec('CREATE TEMPORARY TABLE wallet_topups(id BIGINT PRIMARY KEY,wallet_id BIGINT,amount_cents BIGINT,provider_capture_id TEXT,state TEXT)');
$db->exec("INSERT INTO wallet_accounts VALUES(1,450,0)");
$db->exec("INSERT INTO billable_operations VALUES(7,1,'CHARGED',1000,0,550)");
$db->exec("INSERT INTO wallet_topups VALUES(3,1,1000,'CAPTURE_123456','COMPLETED')");
$db->exec("INSERT INTO wallet_ledger VALUES(1,1,NULL,'topup:3','TOPUP',1000,0,'CAPTURE_123456'),(2,1,7,'reserve:7','RESERVE',-1000,1000,NULL),(3,1,7,'settle:7','CHARGE_AND_RELEASE',450,-1000,NULL)");
$valid=WalletIntegrityAudit::inspect($db,1);
if(!$valid['ok']||$valid['available_cents']!==450||$valid['ledger_available_cents']!==450)throw new RuntimeException('VALID_AVAILABLE_LEDGER_REJECTED:'.json_encode($valid));
$db->exec('UPDATE wallet_accounts SET available_cents=451 WHERE id=1');
$mismatch=WalletIntegrityAudit::inspect($db,1);
if($mismatch['ok']||!in_array('WALLET_AVAILABLE_TOTAL_MISMATCH',$mismatch['issues'],true))throw new RuntimeException('BALANCE_DRIFT_NOT_DETECTED');
$db->exec('UPDATE wallet_accounts SET available_cents=450 WHERE id=1');
$db->exec('UPDATE wallet_ledger SET available_delta_cents=451 WHERE id=3');
$tampered=WalletIntegrityAudit::inspect($db,1);
if($tampered['ok']||!in_array('WALLET_AVAILABLE_TOTAL_MISMATCH',$tampered['issues'],true)||$tampered['operations'][0]['ok'])throw new RuntimeException('LEDGER_TAMPER_NOT_DETECTED');
$db->exec('INSERT INTO wallet_accounts VALUES(2,0,0)');
$db->exec("INSERT INTO wallet_ledger VALUES(4,2,8,'large:1','ADJUSTMENT',9223372036854775807,0,NULL),(5,2,8,'large:2','ADJUSTMENT',1,0,NULL)");
$overflow=WalletIntegrityAudit::inspect($db,2);
if($overflow['ok']||!in_array('LEDGER_AVAILABLE_SUM_OVERFLOW',$overflow['issues'],true))throw new RuntimeException('AVAILABLE_LEDGER_OVERFLOW_NOT_DETECTED');
echo "PASS available-balance ledger reconciliation v467\n";
