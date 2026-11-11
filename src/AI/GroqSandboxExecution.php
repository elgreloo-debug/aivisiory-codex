<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqWorkbenchAdapter.php';require_once __DIR__.'/GroqRuntimeSecret.php';require_once __DIR__.'/GroqUsageCost.php';require_once __DIR__.'/ProviderRequestBuilder.php';require_once __DIR__.'/../Finance/WalletReservationRepository.php';
use AIVisiory\Finance\WalletReservationRepository as Wallet;
/** Automatic injected-transport acceptance in disposable MySQL only. No production entry point. */
final class GroqSandboxExecution {
 private static function guard(\PDO $db):void {
  if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||$db->getAttribute(\PDO::ATTR_DRIVER_NAME)!=='mysql'||$db->query('SELECT DATABASE()')->fetchColumn()!=='aivisiory_integration_test')throw new \LogicException('GROQ_SANDBOX_ONLY');
  if($db->inTransaction())throw new \LogicException('NESTED_SANDBOX_TRANSACTION');
 }
 public static function run(\PDO $db,int $tenant,int $user,int $project,string $service,array $facts,string $key,array $pricing,int $testQuoteCents,callable $transport,string $lang='en'):array {
  self::guard($db);\AIVisiory\LocalAnalysis\LocalReportStore::project($db,$tenant,$user,$project);
  if(!preg_match('/^[a-f0-9]{32}$/D',$key)||$testQuoteCents<1||$testQuoteCents>10000)throw new \InvalidArgumentException('INVALID_SANDBOX_REQUEST');
  $digest=GroqWorkbenchAdapter::inputDigest($service,$facts,$lang);
  $prepared=OfflineAIService::prepare($service,$facts,['language'=>$lang==='ua'?'uk':$lang,'objective'=>'Synthetic disposable sandbox acceptance only.']);
  $template=ProviderRequestBuilder::build($prepared,['status'=>'OFFLINE_PREFLIGHT_ONLY','can_execute'=>false,'service_id'=>$service,'provider'=>'groq','model'=>GroqWorkbenchAdapter::MODEL,'max_output_tokens'=>512]);
  $requestHash=GroqUsageCost::requestDigest($template);
  $quote=['currency'=>'USD','service_id'=>$service,'client_price_cents'=>$testQuoteCents,'price_status'=>'ESTIMATE_VERIFIED_INPUTS','billing_model'=>'FIXED_PRICE','sandbox_only'=>true,'tenant_id'=>$tenant,'project_id'=>$project,'input_sha256'=>$digest,'request_sha256'=>$requestHash,'pricing'=>$pricing];
  $s=$db->prepare('SELECT o.state FROM billable_operations o JOIN wallet_accounts w ON w.id=o.wallet_id WHERE w.user_id=? AND o.idempotency_key=?');$s->execute([$user,'groq-test:'.$project.':'.$key]);$previous=$s->fetchColumn();$secret=null;
  if($previous===false||$previous==='RESERVED'){GroqUsageCost::ceiling($pricing,GroqWorkbenchAdapter::MODEL,100000,512);$secret=GroqRuntimeSecret::load();}
  $reservation=Wallet::reserve($db,$user,$service,'groq-test:'.$project.':'.$key,$testQuoteCents,$quote);$operation=$reservation['operation_id'];
  if($reservation['state']==='CHARGED'){
   $s=$db->prepare('SELECT id FROM service_runs WHERE tenant_id=? AND user_id=? AND project_id=? AND request_key=?');$s->execute([$tenant,$user,$project,$key]);$id=$s->fetchColumn();if(!$id)throw new \RuntimeException('SANDBOX_RESULT_MISSING');
   return ['state'=>'CHARGED','operation_id'=>$operation,'report_id'=>(int)$id,'replayed'=>true,'test_only'=>true,'production_enabled'=>false];
  }
  if($reservation['state']!=='RESERVED')return ['state'=>$reservation['state'],'operation_id'=>$operation,'replayed'=>true,'test_only'=>true,'production_enabled'=>false];
  if($secret===null){GroqUsageCost::ceiling($pricing,GroqWorkbenchAdapter::MODEL,100000,512);$secret=GroqRuntimeSecret::load();}
  try{Wallet::start($db,$user,$operation);}catch(\DomainException $e){if($e->getMessage()!=='OPERATION_NOT_DISPATCHABLE')throw $e;return ['state'=>'IN_PROGRESS','operation_id'=>$operation,'replayed'=>true,'test_only'=>true,'production_enabled'=>false];}
  try{
   $raw=$transport($template,$secret);if(!is_string($raw))throw new \RuntimeException('INVALID_TEST_TRANSPORT_RESPONSE');
   $review=GroqFixtureReview::review($prepared,GroqWorkbenchAdapter::MODEL,$raw);$cost=GroqUsageCost::reviewUsage($pricing,GroqWorkbenchAdapter::MODEL,$review['usage'],100000,512);if(!$cost['usage_within_cap'])throw new \RuntimeException('PROVIDER_TOKEN_CAP_EXCEEDED');
   $saved=GroqWorkbenchAdapter::saveImported($db,$tenant,$user,$project,$service,$facts,gmdate('Y-m-d\TH:i:s\Z'),$raw,$digest,$key,$lang);
   $settled=Wallet::settle($db,$user,$operation,$testQuoteCents);
   return ['state'=>$settled['state'],'operation_id'=>$operation,'report_id'=>$saved['report_id'],'replayed'=>false,'cost_review'=>$cost,'test_only'=>true,'production_enabled'=>false];
  }catch(\Throwable $e){Wallet::flagForReview($db,$user,$operation);return ['state'=>'REVIEW_REQUIRED','operation_id'=>$operation,'replayed'=>false,'reason'=>'SANDBOX_EXECUTION_UNCERTAIN','test_only'=>true,'production_enabled'=>false];}
 }
}
