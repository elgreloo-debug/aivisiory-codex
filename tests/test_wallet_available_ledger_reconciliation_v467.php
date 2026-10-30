<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletIntegrityAudit.php';
use AIVisiory\Finance\WalletIntegrityAudit;
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){echo "PARTIAL: PDO SQLite unavailable\n";exit(0);}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE wallet_accounts(id INTEGER PRIMARY KEY,available_cents INTEGER NOT NULL,reserved_cents INTEGER NOT NULL)');
$db->exec('CREATE TABLE billable_operations(id INTEGER PRIMARY KEY,wallet_id INTEGER,state TEXT,quote_cents INTEGER,reserved_cents INTEGER,charged_cents INTEGER)');
$db->exec('CREATE TABLE wallet_ledger(id INTEGER PRIMARY KEY,wallet_id INTEGER,operation_id INTEGER,event_key TEXT,event_type TEXT,available_delta_cents INTEGER,reserved_delta_cents INTEGER,external_reference TEXT)');
$db->exec('CREATE TABLE wallet_topups(id INTEGER PRIMARY KEY,wallet_id INTEGER,amount_cents INTEGER,provider_capture_id TEXT,state TEXT)');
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
