<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletReservationRepository.php';
require_once __DIR__.'/../src/Platform/ProviderResponseNormalizer.php';
require_once __DIR__.'/../src/Platform/ProviderProtocolContracts.php';
require_once __DIR__.'/../src/Security.php';
use AIVisiory\Finance\WalletReservationRepository as Wallet;
use AIVisiory\Platform\ProviderResponseNormalizer as Provider;
use AIVisiory\Platform\ProviderProtocolContracts as Protocol;
use AIVisiory\Security\Security;
$n=0;
function check225(bool $condition,string $label):void {global $n;if(!$condition)throw new RuntimeException('FAIL '.$label);$n++;echo "PASS $label\n";}
function throws225(callable $f,string $label):void {try{$f();}catch(Throwable){check225(true,$label);return;}throw new RuntimeException('FAIL '.$label);}
final class StubStatement225 extends PDOStatement {
 public function __construct(private StubPDO225 $db,private string $sql){}
 public function execute(?array $params=null):bool {$this->db->queries[]=['sql'=>$this->sql,'params'=>$params];if($this->db->failWrite && str_starts_with($this->sql,'UPDATE wallet_accounts'))throw new RuntimeException('SIMULATED_WRITE_FAILURE');return true;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed {
  if(str_contains($this->sql,'FROM wallet_accounts'))return $this->db->wallet;
  if(str_contains($this->sql,'FROM billable_operations'))return $this->db->operation;
  return false;
 }
 public function rowCount():int{return 1;}
}
final class StubPDO225 extends PDO {
 public bool $active=false,$failWrite=false;public int $begins=0,$commits=0,$rollbacks=0;public array $queries=[];
 public ?array $wallet=['id'=>7,'monthly_limit_cents'=>null,'available_cents'=>2000,'reserved_cents'=>0];public ?array $operation=null;
 public function __construct(){}
 public function getAttribute(int $attribute):mixed{if($attribute===PDO::ATTR_DRIVER_NAME)return 'unit-test-double';throw new LogicException('Unsupported test PDO attribute');}
 public function beginTransaction():bool {if($this->active)throw new RuntimeException('nested');$this->active=true;$this->begins++;return true;}
 public function inTransaction():bool{return $this->active;}
 public function commit():bool{$this->active=false;$this->commits++;return true;}
 public function rollBack():bool{$this->active=false;$this->rollbacks++;return true;}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new StubStatement225($this,$query);}
 public function lastInsertId(?string $name=null):string|false{return '19';}
}
$snapshot=['currency'=>'USD','service_id'=>'seo_audit','client_price_cents'=>400,'price_status'=>'ESTIMATE_VERIFIED_INPUTS'];
$key='request:offline-v225-01';
$db=new StubPDO225();
$created=Wallet::reserve($db,42,'seo_audit',$key,400,$snapshot);
check225($created['operation_id']===19 && $created['replayed']===false,'reservation new operation');
check225($db->begins===1 && $db->commits===1 && $db->rollbacks===0,'reservation transaction committed');
check225(count(array_filter($db->queries,fn($q)=>str_contains($q['sql'],'FOR UPDATE')))>=2,'wallet and idempotency reads locked');
check225(count(array_filter($db->queries,fn($q)=>str_contains($q['sql'],'INSERT INTO wallet_ledger')))===1,'single reserve ledger event');
$db=new StubPDO225();$db->operation=['id'=>19,'service_id'=>'seo_audit','quote_cents'=>400,'quote_snapshot_json'=>json_encode($snapshot),'state'=>'RESERVED','reserved_cents'=>400];
$replay=Wallet::reserve($db,42,'seo_audit',$key,400,$snapshot);
check225($replay['replayed']===true && $db->commits===1,'same-key replay recognized');
check225(count(array_filter($db->queries,fn($q)=>str_starts_with($q['sql'],'UPDATE')||str_starts_with($q['sql'],'INSERT')))===0,'replay makes no financial writes');
throws225(fn()=>Wallet::reserve($db,42,'seo_audit',$key,401,[...$snapshot,'client_price_cents'=>401]),'changed quote rejected on same key');
check225($db->rollbacks===1,'conflicting replay rolls back');
$db=new StubPDO225();$db->failWrite=true;
throws225(fn()=>Wallet::reserve($db,42,'seo_audit',$key,400,$snapshot),'injected write failure propagates');
check225($db->rollbacks===1 && $db->commits===0 && !$db->inTransaction(),'write failure rolls back transaction');
$db=new StubPDO225();$db->wallet=null;
throws225(fn()=>Wallet::reserve($db,42,'seo_audit',$key,400,$snapshot),'missing wallet fails closed');
check225($db->rollbacks===1,'missing wallet rollback');
$db=new StubPDO225();$db->operation=['id'=>19,'state'=>'RUNNING','reserved_cents'=>400,'quote_cents'=>400,'charged_cents'=>0];
throws225(fn()=>Wallet::cancel($db,42,19),'running operation cannot cancel');
check225($db->rollbacks===1,'running cancellation rolls back');
$db=new StubPDO225();$db->operation=['id'=>19,'state'=>'CHARGED','reserved_cents'=>0,'quote_cents'=>400,'charged_cents'=>200];
check225(Wallet::settle($db,42,19,200)['replayed']===true,'same settlement replay');
throws225(fn()=>Wallet::settle($db,42,19,201),'different settlement replay rejected');
$db=new StubPDO225();$db->operation=['id'=>19,'state'=>'RUNNING','reserved_cents'=>400,'quote_cents'=>400,'charged_cents'=>0];
throws225(fn()=>Wallet::reconcile($db,42,19,200,'reviewer1','evidence reference 123'),'reconcile requires review state');
$db=new StubPDO225();$db->operation=['id'=>19,'state'=>'REVIEW_REQUIRED','reserved_cents'=>400,'quote_cents'=>400,'charged_cents'=>0];
throws225(fn()=>Wallet::reconcile($db,42,19,401,'reviewer1','evidence reference 123'),'reconciliation overcharge rejected');
check225($db->rollbacks===1,'overcharge rollback');
// Negative project/URL access must not query DB.
$db=new StubPDO225();
check225(!Security::projectAccess($db,0,42,7) && !Security::urlAccess($db,1,1,0) && count($db->queries)===0,'invalid scope denied without SQL');
// Provider errors: never treat throttling, provider error or partial task failure as a successful paid result.
foreach(['groq','anthropic','dataforseo','google_gsc','google_ga4','pagespeed','paypal'] as $id){
 $out=Provider::normalize($id,429,'{"error":{"message":"throttled"}}');
 $retryable=in_array($id,['google_gsc','google_ga4','pagespeed'],true);
 check225($out['ok']===false && $out['retryable']===$retryable,'429 normalized with provider retry policy '.$id);
 check225(!Protocol::retryDecision($id,503,false,true),'write retry blocked '.$id);
}
foreach([400,401,403,408,429,500,503] as $code){$out=Provider::normalize('groq',$code,'{"message":"failure"}');check225($out['ok']===false,'HTTP failure '.$code);}
throws225(fn()=>Provider::normalize('groq',200,'{broken'),'malformed provider JSON');
throws225(fn()=>Provider::normalize('groq',200,'[]'),'invalid provider payload');
throws225(fn()=>Provider::normalize('anthropic',200,'{"content":[]}'),'missing Anthropic usage');
throws225(fn()=>Provider::normalize('pagespeed',200,'{"id":"abc"}'),'missing lighthouse data');
$partial=Provider::normalize('dataforseo',200,'{"status_code":20000,"tasks":[{"status_code":20000},{"status_code":40000,"status_message":"error"}]}');
check225($partial['ok']===false && count($partial['task_errors'])===1,'partial DataForSEO task failure');
throws225(fn()=>Provider::normalize('dataforseo',200,'{"status_code":20000,"tasks":[{}]}'),'missing DataForSEO task status');
check225(Provider::normalize('google_gsc',200,'{}')['empty']===true,'GSC empty valid');
check225(Provider::normalize('google_ga4',200,'{"rows":[]}')['empty']===true,'GA4 empty valid');
throws225(fn()=>Provider::normalize('google_ga4',200,'{"rows":"wrong"}'),'GA4 invalid rows rejected');
check225(Provider::normalize('paypal',200,'{"error":"invalid_token","access_token":"fake"}')['ok']===false,'PayPal error inside 200 rejected');
echo "TOTAL $n PASS\n";
