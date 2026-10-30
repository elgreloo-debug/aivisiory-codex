<?php
declare(strict_types=1);
/**
 * REAL MySQL integration test. ONLY for disposable aivisiory_integration_test DB.
 * Returns 77 when unavailable; never auto-creates databases or runs migrations.
 */
if(PHP_SAPI!=='cli'){http_response_code(404);exit(2);}
$dsn=(string)(getenv('AIVISIORY_DSN')?:'');
if(getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||!str_starts_with($dsn,'mysql:')||!str_contains($dsn,'dbname=aivisiory_integration_test')||!extension_loaded('pdo_mysql')){
 echo "SKIP: disposable MySQL 8 environment not configured\n";exit(77);
}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/Finance/WalletReservationRepository.php';
use AIVisiory\Infrastructure\Db;
use AIVisiory\Security\Security;
use AIVisiory\Finance\WalletReservationRepository as Wallet;
$ids=['tenants'=>[],'users'=>[],'wallets'=>[]];
function must225(bool $b,string $why):void {if(!$b)throw new RuntimeException($why);echo "PASS $why\n";}
function insert225(PDO $db,string $sql,array $args):int{$q=$db->prepare($sql);$q->execute($args);return (int)$db->lastInsertId();}
try{
 $db=Db::connect();
 must225((string)$db->query('SELECT DATABASE()')->fetchColumn()==='aivisiory_integration_test','disposable database name');
 $needed=['tenants','users','tenant_memberships','projects','project_memberships','project_urls','wallet_accounts','billable_operations','wallet_ledger'];
 $q=$db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
 foreach($needed as $table){$q->execute([$table]);must225((int)$q->fetchColumn()===1,'table '.$table);}
 $token=bin2hex(random_bytes(8));
 // Tenant test is rolled back in its entirety.
 $db->beginTransaction();
 try {
  $t1=insert225($db,'INSERT INTO tenants(name) VALUES(?)',['testA-'.$token]);
  $t2=insert225($db,'INSERT INTO tenants(name) VALUES(?)',['testB-'.$token]);
  $u1=insert225($db,'INSERT INTO users(email) VALUES(?)',['a-'.$token.'@example.invalid']);
  $u2=insert225($db,'INSERT INTO users(email) VALUES(?)',['b-'.$token.'@example.invalid']);
  $q=$db->prepare('INSERT INTO tenant_memberships(tenant_id,user_id,role) VALUES(?,?,?)');
  $q->execute([$t1,$u1,'owner']);$q->execute([$t2,$u2,'owner']);
  $p1=insert225($db,'INSERT INTO projects(tenant_id,hostname) VALUES(?,?)',[$t1,'a-'.$token.'.example.invalid']);
  $q=$db->prepare('INSERT INTO project_memberships(tenant_id,project_id,user_id) VALUES(?,?,?)');$q->execute([$t1,$p1,$u1]);
  $url='https://a-'.$token.'.example.invalid/';
  $urlId=insert225($db,'INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,UNHEX(SHA2(?,256)))',[$t1,$p1,$url,$url]);
  must225(Security::projectAccess($db,$t1,$u1,$p1),'tenant owner project access');
  must225(!Security::projectAccess($db,$t2,$u2,$p1),'other tenant cannot access project');
  must225(!Security::projectAccess($db,$t1,$u2,$p1),'other user cannot access project');
  must225(Security::urlAccess($db,$t1,$p1,$urlId),'owned URL access');
  must225(!Security::urlAccess($db,$t2,$p1,$urlId),'other tenant URL denied');
  $db->prepare('UPDATE project_memberships SET revoked_at=NOW() WHERE tenant_id=? AND project_id=? AND user_id=?')->execute([$t1,$p1,$u1]);
  must225(!Security::projectAccess($db,$t1,$u1,$p1),'revoked membership denied');
 } finally {$db->rollBack();}
 // Wallet repository owns its own transactions; committed fixtures must be explicitly cleaned.
 $u=insert225($db,'INSERT INTO users(email) VALUES(?)',['wallet-'.$token.'@example.invalid']);$ids['users'][]=$u;
 $w=insert225($db,'INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,?,?)',[$u,'USD',1000]);$ids['wallets'][]=$w;
 $snap=['currency'=>'USD','service_id'=>'seo_audit','client_price_cents'=>400,'price_status'=>'ESTIMATE_VERIFIED_INPUTS'];
 $key='integration:'.$token;
 $op=Wallet::reserve($db,$u,'seo_audit',$key,400,$snap);
 must225(!$op['replayed'],'wallet first reservation');
 must225(Wallet::reserve($db,$u,'seo_audit',$key,400,$snap)['replayed'],'wallet replay');
 $q=$db->prepare('SELECT available_cents,reserved_cents FROM wallet_accounts WHERE id=?');$q->execute([$w]);$row=$q->fetch();
 must225((int)$row['available_cents']===600&&(int)$row['reserved_cents']===400,'reservation exact balances');
 $start=Wallet::start($db,$u,$op['operation_id']);must225($start['dispatch_claimed'],'single dispatch claim');
 $settled=Wallet::settle($db,$u,$op['operation_id'],250);
 must225((int)$settled['released_cents']===150,'unused reserve released');
 must225(Wallet::settle($db,$u,$op['operation_id'],250)['replayed'],'settlement idempotent');
 $q->execute([$w]);$row=$q->fetch();
 must225((int)$row['available_cents']===750&&(int)$row['reserved_cents']===0,'settlement exact balances');
 $q=$db->prepare('SELECT COUNT(*) FROM wallet_ledger WHERE wallet_id=?');$q->execute([$w]);
 must225((int)$q->fetchColumn()===2,'exactly one reserve and one settlement ledger');
 echo "RESULT PASS\n";
} catch(Throwable $e){
 fwrite(STDERR,'RESULT FAIL '.get_class($e).' '.$e->getMessage()."\n");$exitCode=1;
} finally {
 if(isset($db)){
  if($db->inTransaction())$db->rollBack();
  foreach($ids['wallets'] as $w){
   $db->prepare('DELETE FROM wallet_ledger WHERE wallet_id=?')->execute([$w]);
   $db->prepare('DELETE FROM billable_operations WHERE wallet_id=?')->execute([$w]);
   $db->prepare('DELETE FROM wallet_accounts WHERE id=?')->execute([$w]);
  }
  foreach($ids['users'] as $u)$db->prepare('DELETE FROM users WHERE id=?')->execute([$u]);
 }
}
exit($exitCode??0);
