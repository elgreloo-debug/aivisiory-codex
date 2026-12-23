<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqModelPolicy.php';
require_once __DIR__.'/../Services/ProjectQueueLimits.php';require_once __DIR__.'/../ServiceWorkbench/PilotLimits.php';require_once __DIR__.'/../DataLifecycle/Policy.php';require_once __DIR__.'/GroqTaskPrompts.php';require_once __DIR__.'/GroqWorkbenchAdapter.php';require_once __DIR__.'/GroqQuoteConsent.php';require_once __DIR__.'/GroqUsageCost.php';require_once __DIR__.'/GroqRuntimeSecret.php';require_once __DIR__.'/GroqTransport.php';require_once __DIR__.'/ProviderRequestBuilder.php';require_once __DIR__.'/../Finance/FixedJobQuoteRegistry.php';require_once __DIR__.'/../Finance/WalletReservationRepository.php';require_once __DIR__.'/../Integration/ExternalIntegrationPolicy.php';
use AIVisiory\Finance\{CanonicalJson,FixedJobQuoteRegistry,WalletReservationRepository as Wallet};
use AIVisiory\LocalAnalysis\LocalReportStore;use AIVisiory\ServiceWorkbench\Store;
/** Durable queue. Real dispatch AND billing stay blocked by server flags and integration policy. */
final class GroqJobService {
 public function __construct(private \PDO $db,private string $clientPrices,private string $providerPrices,private string $consentSecret,private bool $testMode=false){
  if($db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql'||strlen($consentSecret)<32)throw new \InvalidArgumentException('INVALID_GROQ_JOB_CONFIG');
  if($testMode&&(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||$db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test'))throw new \LogicException('GROQ_TEST_DATABASE_REQUIRED');
 }
 private function enabled():void {
  if($this->testMode)return;
  if(getenv('AIVISIORY_GROQ_PRODUCTION_DISPATCH')!=='ENABLED'||getenv('AIVISIORY_GROQ_CUSTOMER_BILLING')!=='ENABLED')throw new \LogicException('GROQ_PRODUCTION_DISABLED');
  \AIVisiory\Integration\ExternalIntegrationPolicy::assertApproved('groq_jobs');
 }
 private function transaction(callable $fn):array {
  if($this->db->inTransaction())throw new \LogicException('NESTED_GROQ_TRANSACTION');$this->db->beginTransaction();
  try{\AIVisiory\DataLifecycle\Policy::readLock($this->db);$out=$fn();$this->db->commit();return $out;}catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 /** Serialize project admissions/claims before starting a financial transaction.
  * A named lock avoids stale REPEATABLE READ counts and cross-user row-lock inversion.
  * Never held across provider I/O. All pilot workers must use the same flag.
  */
 private function projectTransaction(array $r,callable $fn):array {
  if(!\AIVisiory\ServiceWorkbench\PilotLimits::enabled())return $this->transaction($fn);
  if($this->db->inTransaction())throw new \LogicException('NESTED_GROQ_TRANSACTION');
  try{$name=\AIVisiory\Services\ProjectQueueLimits::acquire($this->db,'groq',(int)$r['project_id']);}catch(\RuntimeException $e){if($e->getMessage()==='PROJECT_QUEUE_BUSY')throw new \RuntimeException('GROQ_PROJECT_BUSY');throw $e;}
  try{return $this->transaction($fn);}finally{\AIVisiory\Services\ProjectQueueLimits::release($this->db,$name);}
 }
 private function row(string $id,bool $lock=false):array {
  if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \InvalidArgumentException('INVALID_GROQ_JOB_ID');
  $s=$this->db->prepare('SELECT * FROM groq_execution_jobs WHERE id=?'.($lock?' FOR UPDATE':''));$s->execute([$id]);$r=$s->fetch(\PDO::FETCH_ASSOC);if(!$r)throw new \RuntimeException('GROQ_JOB_NOT_FOUND');
  $snapshot=json_decode($r['snapshot_json'],true,64,JSON_THROW_ON_ERROR);if(!is_array($snapshot)||!hash_equals($r['snapshot_sha256'],CanonicalJson::digest($snapshot)))throw new \RuntimeException('GROQ_SNAPSHOT_CORRUPTED');$r['snapshot']=$snapshot;return $r;
 }
 private static function time(string $s):int{return (new \DateTimeImmutable($s,new \DateTimeZone('UTC')))->getTimestamp();}
 private static function stamp(int $n):string{return gmdate('Y-m-d H:i:s',$n);}
 private static function publicRow(array $r):array{return ['job_id'=>$r['id'],'state'=>$r['state'],'service'=>$r['service_id'],'language'=>$r['language'],'report_id'=>$r['report_id']===null?null:(int)$r['report_id'],'operation_id'=>$r['operation_id']===null?null:(int)$r['operation_id'],'error_code'=>$r['error_code'],'test_only'=>($r['snapshot']['test_only']??false)===true];}
 private function scoped(int $tenant,int $user,int $project,string $id):array {
  LocalReportStore::project($this->db,$tenant,$user,$project);$r=$this->row($id);if((int)$r['tenant_id']!==$tenant||(int)$r['user_id']!==$user||(int)$r['project_id']!==$project)throw new \RuntimeException('GROQ_JOB_NOT_FOUND');return $r;
 }
 private function privateFile(string $path):void {
  $real=realpath($path);$public=realpath(__DIR__.'/../../public');if(!$real||!is_file($path)||is_link($path)||filesize($path)>65536||fileperms($path)&0022||$public&&str_starts_with($real,$public.'/'))throw new \RuntimeException('UNSAFE_GROQ_PRICING_CONFIG');
 }
 public function quote(int $tenant,int $user,int $project,string $service,array $facts,string $key,string $lang='en',?int $now=null):array {
  $this->enabled();$now??=time();LocalReportStore::project($this->db,$tenant,$user,$project);if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new \InvalidArgumentException('INVALID_GROQ_REQUEST_KEY');$lang=$lang==='ua'?'uk':$lang;$digest=GroqWorkbenchAdapter::inputDigest($service,$facts,$lang);$frozen=OfflineAIService::prepare($service,$facts,['language'=>$lang]);$facts=json_decode(json_encode($frozen['facts'],JSON_THROW_ON_ERROR),true,64,JSON_THROW_ON_ERROR);$digest=GroqWorkbenchAdapter::inputDigest($service,$facts,$lang);
  $s=$this->db->prepare('SELECT id FROM groq_execution_jobs WHERE tenant_id=? AND project_id=? AND user_id=? AND request_key=?');$s->execute([$tenant,$project,$user,$key]);$old=$s->fetchColumn();
  if($old){$r=$this->row($old);if($r['service_id']!==$service||$r['language']!==$lang||$r['snapshot']['input_sha256']!==$digest)throw new \DomainException('IDEMPOTENCY_CONFLICT');return $this->offer($r,$now);}
  $this->privateFile($this->clientPrices);$this->privateFile($this->providerPrices);$price=json_decode(file_get_contents($this->providerPrices),true,32,JSON_THROW_ON_ERROR);if(!is_array($price))throw new \InvalidArgumentException('INVALID_GROQ_PRICING');$price=GroqModelPolicy::select($price,$service);
  $model=$price['model'];
  $pricing=GroqUsageCost::pricing($price,$model,new \DateTimeImmutable('@'.$now));$input=$price['max_input_tokens']??100000;$output=$price['max_output_tokens']??512;if(!is_int($input)||!is_int($output))throw new \InvalidArgumentException('INVALID_GROQ_TOKEN_CAP');$ceiling=GroqUsageCost::ceiling($pricing,$model,$input,$output,new \DateTimeImmutable('@'.$now));
  $prepared=OfflineAIService::prepare($service,$facts,['language'=>$lang,'objective'=>'Review supplied observations; no invented measurements or automatic application.']);$template=ProviderRequestBuilder::build($prepared,['status'=>'OFFLINE_PREFLIGHT_ONLY','can_execute'=>false,'service_id'=>$service,'provider'=>'groq','model'=>$model,'max_output_tokens'=>$output]);$template=GroqTaskPrompts::apply($template,$service,$lang);unset($template['body']['temperature']);$template['body']['reasoning_effort']='low';$template['body']['stream']=false;GroqIntegrationContract::inspectRequest($template);$requestHash=GroqUsageCost::requestDigest($template);$client=$this->testMode?FixedJobQuoteRegistry::resolve($service,$this->clientPrices)
   :FixedJobQuoteRegistry::commercial($service,$this->clientPrices,$ceiling['ceiling_micro_usd']);
  $snapshot=['service'=>$service,'language'=>$lang,'facts'=>$prepared['facts'],'input_sha256'=>$digest,'template'=>$template,'request_sha256'=>$requestHash,'provider_pricing'=>$pricing,'input_cap'=>$input,'output_cap'=>$output,'provider_cost_cap_micro_usd'=>$ceiling['ceiling_micro_usd'],'quote'=>$client,'test_only'=>$this->testMode];
  return $this->transaction(function()use($tenant,$user,$project,$service,$key,$lang,$snapshot,$now){
   $s=$this->db->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$s->execute([$user]);\AIVisiory\Security\Security::lockProjectAccess($this->db,$tenant,$user,$project);
   $s=$this->db->prepare('SELECT id FROM groq_execution_jobs WHERE tenant_id=? AND project_id=? AND user_id=? AND request_key=?');$s->execute([$tenant,$project,$user,$key]);$old=$s->fetchColumn();if($old){$r=$this->row($old);if(!hash_equals($r['snapshot_sha256'],CanonicalJson::digest($snapshot)))throw new \DomainException('IDEMPOTENCY_CONFLICT');return $this->offer($r,$now);}
   $s=$this->db->prepare("SELECT COUNT(*) FROM groq_execution_jobs WHERE tenant_id=? AND user_id=? AND state IN('QUOTED','QUEUED','RUNNING','REVIEW_REQUIRED') AND (state IN('RUNNING','REVIEW_REQUIRED') OR expires_at>?)");$s->execute([$tenant,$user,self::stamp($now)]);if((int)$s->fetchColumn()>=8)throw new \RuntimeException('GROQ_ACTIVE_QUOTA');
   $id=bin2hex(random_bytes(16));$s=$this->db->prepare('INSERT INTO groq_execution_jobs(id,tenant_id,project_id,user_id,request_key,service_id,language,snapshot_json,snapshot_sha256,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?)');$s->execute([$id,$tenant,$project,$user,$key,$service,$lang,json_encode($snapshot,JSON_THROW_ON_ERROR),CanonicalJson::digest($snapshot),self::stamp($now+900)]);return $this->offer($this->row($id),$now);
  });
 }
 private function offer(array $r,int $now):array {
  $out=self::publicRow($r)+['quote'=>$r['snapshot']['quote'],'provider_cost_cap_micro_usd'=>$r['snapshot']['provider_cost_cap_micro_usd'],'expires_at'=>$r['expires_at']];if($r['state']==='QUOTED'){if(self::time($r['expires_at'])<=$now)throw new \DomainException('GROQ_QUOTE_EXPIRED');$out['confirmation_token']=GroqQuoteConsent::issue($r,$r['snapshot'],self::time($r['expires_at']),$this->consentSecret);}return $out;
 }
 private function operationQuote(array $r):array{return $r['snapshot']['quote']+['groq_job_id'=>$r['id'],'groq_snapshot_sha256'=>$r['snapshot_sha256'],'request_sha256'=>$r['snapshot']['request_sha256']];}
 private function lockFinancial(array $initial,bool $allowNoWallet=false):array {
  $s=$this->db->prepare("SELECT id FROM wallet_accounts WHERE user_id=? AND currency='USD' FOR UPDATE");$s->execute([(int)$initial['user_id']]);$wallet=$s->fetchColumn();if(!$wallet&&!$allowNoWallet)throw new \DomainException('WALLET_NOT_FOUND');
  $fresh=$this->row($initial['id']);foreach(['tenant_id','project_id','user_id','snapshot_sha256'] as $key)if((string)$fresh[$key]!== (string)$initial[$key])throw new \DomainException('GROQ_SNAPSHOT_CHANGED');
  if($fresh['operation_id']!==null){if(!$wallet)throw new \DomainException('WALLET_NOT_FOUND');$s=$this->db->prepare('SELECT * FROM billable_operations WHERE id=? AND wallet_id=? FOR UPDATE');$s->execute([$fresh['operation_id'],$wallet]);$op=$s->fetch(\PDO::FETCH_ASSOC);if(!$op||!CanonicalJson::storedValueMatches($op['quote_snapshot_json'],$this->operationQuote($fresh)))throw new \DomainException('GROQ_FINANCIAL_BINDING_MISMATCH');}
  return $this->row($initial['id'],true);
 }
 public function confirm(int $tenant,int $user,int $project,string $id,string $token,?int $now=null):array {
  $this->enabled();$now??=time();$initial=$this->scoped($tenant,$user,$project,$id);
  return $this->projectTransaction($initial,function()use($initial,$tenant,$user,$project,$token,$now,$id){$r=$this->lockFinancial($initial);\AIVisiory\Security\Security::lockProjectAccess($this->db,$tenant,$user,$project);
   $checkAt=$r['confirmed_at']===null?$now:self::time($r['confirmed_at']);GroqQuoteConsent::verify($token,$r,$r['snapshot'],$checkAt,$this->consentSecret);
   if(in_array($r['state'],['QUEUED','RUNNING','SUCCEEDED','REVIEW_REQUIRED'],true))return self::publicRow($r)+['replayed'=>true];if($r['state']!=='QUOTED'||self::time($r['expires_at'])<=$now)throw new \DomainException('GROQ_QUOTE_EXPIRED_OR_CANCELLED');
   if(!$this->testMode){
    $this->privateFile($this->clientPrices);
    $current=FixedJobQuoteRegistry::commercial($r['service_id'],$this->clientPrices,$r['snapshot']['provider_cost_cap_micro_usd']);
    if($current['client_price_cents']!==$r['snapshot']['quote']['client_price_cents'])throw new \DomainException('GROQ_PRICE_CHANGED');
   }
   try{\AIVisiory\Services\ProjectQueueLimits::capacity($this->db,'groq',$project,false);}catch(\RuntimeException $e){if($e->getMessage()==='PROJECT_QUEUE_LIMIT')throw new \RuntimeException('GROQ_PROJECT_QUEUE_LIMIT');throw $e;}
   GroqUsageCost::pricing($r['snapshot']['provider_pricing'],GroqModelPolicy::boundModel($r['snapshot']),new \DateTimeImmutable('@'.$now));$reserved=Wallet::reserveWithinTransaction($this->db,$user,$r['service_id'],'groq-job:'.$r['id'],$r['snapshot']['quote']['client_price_cents'],$this->operationQuote($r));
   $s=$this->db->prepare("UPDATE groq_execution_jobs SET state='QUEUED',operation_id=?,confirmed_at=? WHERE id=? AND state='QUOTED'");$s->execute([$reserved['operation_id'],self::stamp($now),$id]);return self::publicRow($this->row($id))+['replayed'=>false];
  });
 }
 public function status(int $tenant,int $user,int $project,string $id):array{return self::publicRow($this->scoped($tenant,$user,$project,$id));}
 public function cancel(int $tenant,int $user,int $project,string $id):array{return $this->cancelRow($this->scoped($tenant,$user,$project,$id),true);}
 private function cancelRow(array $initial,bool $checkAccess):array {
  return $this->transaction(function()use($initial,$checkAccess){$r=$this->lockFinancial($initial,true);if($checkAccess)\AIVisiory\Security\Security::lockProjectAccess($this->db,(int)$r['tenant_id'],(int)$r['user_id'],(int)$r['project_id']);
   if($r['state']==='CANCELLED')return self::publicRow($r)+['replayed'=>true];if(!in_array($r['state'],['QUOTED','QUEUED'],true))throw new \DomainException('GROQ_EXECUTION_ALREADY_STARTED');if($r['operation_id']!==null)Wallet::cancelWithinTransaction($this->db,(int)$r['user_id'],(int)$r['operation_id']);$s=$this->db->prepare("UPDATE groq_execution_jobs SET state='CANCELLED',completed_at=? WHERE id=?");$s->execute([self::stamp(time()),$r['id']]);return self::publicRow($this->row($r['id']));
  });
 }
 private function review(array $initial,string $code):array {
  return $this->transaction(function()use($initial,$code){$r=$this->lockFinancial($initial);if($r['state']==='SUCCEEDED'||$r['state']==='REVIEW_REQUIRED')return self::publicRow($r);if($r['state']!=='RUNNING')throw new \DomainException('GROQ_REVIEW_STATE_CONFLICT');Wallet::flagForReviewWithinTransaction($this->db,(int)$r['user_id'],(int)$r['operation_id']);$s=$this->db->prepare("UPDATE groq_execution_jobs SET state='REVIEW_REQUIRED',error_code=? WHERE id=?");$s->execute([$code,$r['id']]);return self::publicRow($this->row($r['id']));});
 }
 public function execute(string $id,?callable $testTransport=null):array {return $this->executeInternal($id,$testTransport,false);}
 public function executeAcceptance(string $id):array {if(!$this->testMode)throw new \LogicException('GROQ_TEST_DATABASE_REQUIRED');GroqTransport::assertAcceptanceContext($this->db);return $this->executeInternal($id,fn(array $template,string $key)=>GroqTransport::acceptanceRequest($this->db,$template,$key)['raw'],true);}
 private function executeInternal(string $id,?callable $testTransport,bool $acceptance):array {
  $this->enabled();if($testTransport!==null&&!$this->testMode)throw new \LogicException('GROQ_TEST_TRANSPORT_FORBIDDEN');$r=$this->row($id);if($r['state']!=='QUEUED')return self::publicRow($r)+['dispatched'=>false];
  try{LocalReportStore::project($this->db,(int)$r['tenant_id'],(int)$r['user_id'],(int)$r['project_id']);}catch(\RuntimeException $e){if($e->getMessage()!=='FORBIDDEN')throw $e;return $this->cancelRow($r,false)+['dispatched'=>false];}if(self::time($r['expires_at'])<=time())return $this->cancelRow($r,false)+['dispatched'=>false];
  if($this->testMode&&$testTransport===null)throw new \LogicException('GROQ_TEST_TRANSPORT_REQUIRED');$key=GroqRuntimeSecret::load();GroqUsageCost::pricing($r['snapshot']['provider_pricing'],GroqModelPolicy::boundModel($r['snapshot']));
  $claimed=$this->projectTransaction($r,function()use($r){$locked=$this->lockFinancial($r);if($locked['state']!=='QUEUED')return self::publicRow($locked)+['claimed'=>false];\AIVisiory\Security\Security::lockProjectAccess($this->db,(int)$locked['tenant_id'],(int)$locked['user_id'],(int)$locked['project_id']);try{\AIVisiory\Services\ProjectQueueLimits::capacity($this->db,'groq',(int)$locked['project_id'],true);}catch(\RuntimeException $e){if($e->getMessage()==='PROJECT_ACTIVE_LIMIT')return self::publicRow($locked)+['claimed'=>false,'blocked_by_project_limit'=>true];throw $e;}Wallet::startWithinTransaction($this->db,(int)$locked['user_id'],(int)$locked['operation_id']);$claim=bin2hex(random_bytes(16));$s=$this->db->prepare("UPDATE groq_execution_jobs SET state='RUNNING',claim_token=?,started_at=? WHERE id=?");$s->execute([$claim,self::stamp(time()),$locked['id']]);return ['claimed'=>true,'claim'=>$claim];});
  if(!$claimed['claimed'])return $claimed+['dispatched'=>false];
  try{
   $raw=$testTransport!==null?$testTransport($r['snapshot']['template'],$key):GroqTransport::request($r['snapshot']['template'],$key,true)['raw'];if(!is_string($raw))throw new \RuntimeException('INVALID_GROQ_REPLY');
   $model=GroqModelPolicy::boundModel($r['snapshot']);
   $import=GroqWorkbenchAdapter::fromEnvelope($r['service_id'],$r['snapshot']['facts'],gmdate('Y-m-d\TH:i:s\Z'),$raw,$r['snapshot']['input_sha256'],$r['language'],$model);$receipt=$import['data']['_groq_import'];if(!isset($receipt['provider_request_id_sha256']))throw new \RuntimeException('GROQ_PROVIDER_ID_REQUIRED');
   $cost=GroqUsageCost::reviewUsage($r['snapshot']['provider_pricing'],$model,$receipt['reported_usage'],$r['snapshot']['input_cap'],$r['snapshot']['output_cap']);if(!$cost['usage_within_cap']||$cost['calculated_micro_usd']>$r['snapshot']['provider_cost_cap_micro_usd'])throw new \RuntimeException('GROQ_USAGE_EXCEEDS_RESERVATION');
   return $this->transaction(function()use($r,$claimed,$import,$receipt,$cost,$acceptance){$locked=$this->lockFinancial($r);if($locked['state']==='SUCCEEDED')return self::publicRow($locked)+['replayed'=>true];if($locked['state']!=='RUNNING'||!hash_equals($locked['claim_token'],$claimed['claim']))throw new \DomainException('GROQ_CLAIM_LOST');\AIVisiory\Security\Security::lockProjectAccess($this->db,(int)$locked['tenant_id'],(int)$locked['user_id'],(int)$locked['project_id']);
    $execution=['model'=>GroqModelPolicy::boundModel($locked['snapshot']),'test_only'=>$this->testMode,'client_charge_cents'=>$locked['snapshot']['quote']['client_price_cents'],'settlement_status'=>'COMMITTED_WITH_REPORT','task_contract_version'=>$locked['snapshot']['template']['task_contract_version']??'legacy-generic','job_id'=>$locked['id'],'operation_id'=>(int)$locked['operation_id'],'request_sha256'=>$locked['snapshot']['request_sha256'],'provider_request_id_sha256'=>$receipt['provider_request_id_sha256'],'usage'=>$receipt['reported_usage'],'provider_cost_estimate_micro_usd'=>$cost['calculated_micro_usd'],'invoice_verified'=>false,'transport'=>$acceptance?'GROQ_HTTPS_ACCEPTANCE':($this->testMode?'INJECTED_TEST':'GROQ_HTTPS')];
    $saved=Store::saveWithinTransaction($this->db,(int)$locked['tenant_id'],(int)$locked['user_id'],(int)$locked['project_id'],$locked['service_id'],$import['data'],$locked['id'],$locked['language'],$execution);if($saved['replayed'])throw new \DomainException('GROQ_REPORT_ALREADY_EXISTS');Wallet::settleWithinTransaction($this->db,(int)$locked['user_id'],(int)$locked['operation_id'],$locked['snapshot']['quote']['client_price_cents']);$s=$this->db->prepare("UPDATE groq_execution_jobs SET state='SUCCEEDED',report_id=?,provider_request_id_sha256=?,completed_at=? WHERE id=?");$s->execute([$saved['report_id'],$receipt['provider_request_id_sha256'],self::stamp(time()),$locked['id']]);return self::publicRow($this->row($locked['id']))+['dispatched'=>true];
   });
  }catch(\Throwable $e){$safe=in_array($e->getMessage(),['GROQ_RATE_LIMITED','GROQ_AUTH_ERROR','GROQ_TIMEOUT','GROQ_UNAVAILABLE','GROQ_NETWORK_ERROR','GROQ_RESPONSE_TOO_LARGE','GROQ_BAD_REQUEST','GROQ_FORBIDDEN','GROQ_JSON_VALIDATION','GROQ_UNSUPPORTED_PARAMETER','GROQ_TOKEN_LIMIT','GROQ_MODEL_PERMISSION','GROQ_REGION_RESTRICTED','GROQ_MODEL_OR_ROUTE_NOT_FOUND','GROQ_PAYMENT_REQUIRED','INCOMPLETE_RESPONSE'],true)?$e->getMessage():'GROQ_EXECUTION_UNCERTAIN';return $this->review($r,$safe)+['dispatched'=>true];}
 }
 /** Explicit operator waiver of the customer charge, not proof of provider refund/nonexecution. */
 public function releaseReview(array $session,string $id,string $evidenceSha256,string $reason,bool $acknowledgeProviderCost):array {
  require_once __DIR__.'/../Platform/PlatformAuth.php';$admin=\AIVisiory\Platform\PlatformAuth::requireSession($session);
  if(!preg_match('/^[a-f0-9]{64}$/D',$evidenceSha256)||!in_array($reason,['NO_DELIVERABLE','CUSTOMER_PROTECTION'],true)||!$acknowledgeProviderCost)throw new \InvalidArgumentException('INVALID_GROQ_REVIEW');
  $initial=$this->row($id);$evidence=json_encode(['action'=>'GROQ_CUSTOMER_CHARGE_WAIVED','job_id'=>$id,'evidence_sha256'=>$evidenceSha256,'reason'=>$reason,'provider_outcome'=>'UNCONFIRMED','provider_cost_may_remain'=>true],JSON_THROW_ON_ERROR);
  return $this->transaction(function()use($admin,$initial,$evidence){$a=$this->db->prepare('SELECT role,enabled FROM platform_administrators WHERE id=? FOR UPDATE');$a->execute([$admin['id']]);$role=$a->fetch(\PDO::FETCH_ASSOC);if(!$role||!(bool)$role['enabled']||$role['role']!==$admin['role']||!in_array($role['role'],['owner','operator'],true))throw new \RuntimeException('FORBIDDEN');$r=$this->lockFinancial($initial);
   if($r['state']==='CANCELLED'&&$r['error_code']==='GROQ_CUSTOMER_CHARGE_WAIVED'){$a=$this->db->prepare('SELECT reviewer,evidence FROM wallet_reconciliation_audit WHERE operation_id=?');$a->execute([$r['operation_id']]);$old=$a->fetch(\PDO::FETCH_ASSOC);if(!$old||!hash_equals($old['evidence'],$evidence)||$old['reviewer']!=='platform-'.$admin['id'])throw new \DomainException('GROQ_REVIEW_REPLAY_CONFLICT');return self::publicRow($r)+['replayed'=>true];}
   if($r['state']!=='REVIEW_REQUIRED'||$r['report_id']!==null)throw new \DomainException('GROQ_REVIEW_STATE_CONFLICT');
   Wallet::reconcileWithinTransaction($this->db,(int)$r['user_id'],(int)$r['operation_id'],0,'platform-'.$admin['id'],$evidence);
   $a=$this->db->prepare("UPDATE groq_execution_jobs SET state='CANCELLED',completed_at=UTC_TIMESTAMP(),error_code='GROQ_CUSTOMER_CHARGE_WAIVED' WHERE id=?");$a->execute([$r['id']]);$a=$this->db->prepare('INSERT INTO platform_admin_audit(admin_id,event) VALUES(?,?)');$a->execute([$admin['id'],'GROQ_CUSTOMER_CHARGE_WAIVED']);return self::publicRow($this->row($r['id']))+['replayed'=>false];
  });
 }
 public function workNext(?callable $testTransport=null):array{$this->enabled();$s=$this->db->query(\AIVisiory\ServiceWorkbench\PilotLimits::enabled()?\AIVisiory\Services\ProjectQueueLimits::candidateSql('groq'):"SELECT id FROM groq_execution_jobs WHERE state='QUEUED' ORDER BY created_at,id LIMIT 1");$id=$s->fetchColumn();return $id?$this->execute($id,$testTransport):['state'=>'IDLE'];}
 public function recover(int $staleSeconds=300):array {
  $this->enabled();if($staleSeconds<60||$staleSeconds>86400)throw new \InvalidArgumentException('INVALID_GROQ_RECOVERY_INTERVAL');$s=$this->db->prepare("SELECT id FROM groq_execution_jobs WHERE (state IN('QUOTED','QUEUED') AND expires_at<=?) OR(state='RUNNING' AND started_at<=?) ORDER BY created_at,id LIMIT 50");$s->execute([self::stamp(time()),self::stamp(time()-$staleSeconds)]);$out=[];
  foreach($s->fetchAll(\PDO::FETCH_COLUMN) as $id){$r=$this->row($id);try{$out[]=$r['state']==='RUNNING'?$this->review($r,'GROQ_WORKER_LOST'):$this->cancelRow($r,false);}catch(\DomainException $e){if(!in_array($e->getMessage(),['GROQ_EXECUTION_ALREADY_STARTED','GROQ_REVIEW_STATE_CONFLICT'],true))throw $e;}}
  return ['recovered'=>$out];
 }
}
