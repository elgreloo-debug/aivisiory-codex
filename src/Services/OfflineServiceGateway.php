<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/OfflineEvidenceExecutors.php';
require_once __DIR__.'/LocalPageAnalyzer.php';
require_once __DIR__.'/LocalDataProcessors.php';
require_once __DIR__.'/LocalAdditionalProcessors.php';
require_once __DIR__.'/LocalOperationalProcessors.php';
require_once __DIR__.'/LocalMonitoringEvaluator.php';
require_once __DIR__.'/LocalMonitoringTimeline.php';
require_once __DIR__.'/LocalReportRenderer.php';
require_once __DIR__.'/LocalReportCsvExporter.php';
require_once __DIR__.'/LocalContentGapEvaluator.php';
require_once __DIR__.'/LocalDuplicateContentEvaluator.php';
require_once __DIR__.'/LocalCannibalizationEvaluator.php';
require_once dirname(__DIR__).'/Platform/DataForSeoAdapter.php';
require_once dirname(__DIR__).'/Platform/OfflineProviderTransport.php';
require_once dirname(__DIR__).'/Google/OfflineGoogleMetricsAdapter.php';
require_once dirname(__DIR__).'/AI/OfflineProviderFixtureAdapter.php';
require_once dirname(__DIR__).'/AI/OfflineAIService.php';
require_once dirname(__DIR__).'/Seo/SiteInternalLinkGraph.php';
require_once dirname(__DIR__).'/Finance/PayPalOfflineContract.php';
require_once dirname(__DIR__).'/Finance/WalletTopUpRepository.php';
require_once __DIR__.'/OfflineResultMetadata.php';
/** Contract-aware offline orchestration; fixture-only, never a live service or billable operation. */
final class OfflineServiceGateway {
 private array $services=[];
 public function __construct(string $registryPath) {
  $data=json_decode((string)file_get_contents($registryPath),true,512,JSON_THROW_ON_ERROR);
  if(!is_array($data))throw new \InvalidArgumentException('INVALID_REGISTRY');
  foreach($data as $service){
   if(!is_array($service)||!is_string($service['id']??null)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$service['id'])
    ||!is_array($service['inputs']??null)||!array_is_list($service['inputs'])||!is_string($service['output_contract']??null)
    ||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$service['output_contract'])||isset($this->services[$service['id']]))throw new \InvalidArgumentException('INVALID_SERVICE');
   $inputSet=[];foreach($service['inputs'] as $field){
    if(!is_string($field)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$field)||isset($inputSet[$field]))throw new \InvalidArgumentException('INVALID_SERVICE_INPUTS');
    $inputSet[$field]=true;
   }
   $this->services[$service['id']]=$service;
  }
 }
 public function ids():array{return array_keys($this->services);}
 /** Explicit readiness metadata; no claims of external availability or billability. */
 public function readiness():array {
  $result=[];
  foreach($this->ids() as $id){
   if(in_array($id,['monitoring','reports','content_gaps'],true))$state='LOCAL_EVIDENCE_PROCESSOR';
   elseif(in_array($id,LocalOperationalProcessors::SUPPORTED,true))$state='PREPARATION_ONLY';
   elseif(in_array($id,LocalPageAnalyzer::SUPPORTED,true)||in_array($id,LocalDataProcessors::SUPPORTED,true)||in_array($id,LocalAdditionalProcessors::SUPPORTED,true))$state='LOCAL_PROCESSOR';
   elseif(in_array($id,['rank_tracking','competitor_analysis','pagespeed','backlinks'],true))$state='BOUND_FIXTURE_ONLY';
   elseif(in_array($id,['gsc','ga4','gsc_queries'],true))$state='SYNTHETIC_PROVIDER_FIXTURE_ONLY';
   elseif($id==='ai_mentions')$state='AGGREGATED_TARGET_METRICS_FIXTURE_ONLY_PROMPTS_UNSUPPORTED';
   elseif(in_array($id,\AIVisiory\AI\OfflineAIService::SUPPORTED,true))$state='AI_PREPARATION_OR_PROVIDER_ENVELOPE_ONLY';
   else $state='NEEDS_CONNECTION_OR_IMPLEMENTATION';
   $result[$id]=['state'=>$state,'billable'=>false,'live_verified'=>false];
  }
  return $result;
 }

 /** Production-safe offline entrypoint: only genuine local calculations or subject-bound fixtures.
  * Never replays arbitrary output payloads as a completed analysis.
  */
 public function executeVerified(string $id,array $input,?array $fixture=null):array {
  if(!isset($this->services[$id]))throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  if(in_array($id,['monitoring','reports','content_gaps'],true)){
   if($fixture!==null)throw new \InvalidArgumentException('LOCAL_SERVICE_REJECTS_FIXTURE');
   foreach($this->services[$id]['inputs'] as $field){
    if(!array_key_exists($field,$input)||$input[$field]===null||$input[$field]===''||$input[$field]===[])throw new \InvalidArgumentException('MISSING_INPUT:'.$field);
   }
   if($id==='monitoring'){
    if(!is_array($input['rules']??null)||!is_array($input['current']??null)||!is_array($input['previous']??[]))throw new \InvalidArgumentException('INVALID_MONITORING_INPUT');
    return OfflineResultMetadata::attach($this->evaluateMonitoring($input['rules'],$input['current'],$input['previous']??[]),'MONITORING_SNAPSHOT');
   }
   if($id==='reports'){
    if(!is_string($input['report_id']??null)||!is_array($input['record']??null))throw new \InvalidArgumentException('INVALID_REPORT_INPUT');
    return OfflineResultMetadata::attach($this->renderReport($input['report_id'],$input['record']),'REPORT_PREVIEW');
   }
   if(!is_string($input['url']??null)||!is_array($input['target_keywords']??null)||!is_array($input['competitors']??null))throw new \InvalidArgumentException('INVALID_CONTENT_GAP_INPUT');
   return OfflineResultMetadata::attach($this->evaluateContentGaps($input['url'],$input['target_keywords'],$input['competitors']),'CONTENT_GAP_SNAPSHOT');
  }
  if(in_array($id,LocalOperationalProcessors::SUPPORTED,true))throw new \DomainException('SERVICE_PREPARATION_ONLY');
  $local=in_array($id,LocalPageAnalyzer::SUPPORTED,true)
   ||in_array($id,LocalDataProcessors::SUPPORTED,true)
   ||in_array($id,LocalAdditionalProcessors::SUPPORTED,true)
   ||in_array($id,LocalOperationalProcessors::SUPPORTED,true);
  if($local){
   if($fixture!==null)throw new \InvalidArgumentException('LOCAL_SERVICE_REJECTS_FIXTURE');
   $result=$this->executeLocal($id,$input);
   if(($result['source']??null)==='MOCK_FIXTURE' || ($result['execution_kind']??null)==='FIXTURE_REPLAY_ONLY')throw new \LogicException('UNVERIFIED_LOCAL_RESULT');
   return OfflineResultMetadata::attach($result,'LOCAL_PROCESSOR');
  }
  if(in_array($id,['rank_tracking','competitor_analysis','pagespeed','backlinks'],true)){
   if($fixture===null)throw new \InvalidArgumentException('BOUND_FIXTURE_REQUIRED');
   return $this->executeBound($id,$input,$fixture);
  }
  throw new \DomainException('SERVICE_NEEDS_CONNECTION_OR_IMPLEMENTATION');
 }
 /** Bounded, isolated offline batch orchestration. No billing, network calls or silent fixture replay.
  * A failed item never masks another result; caller can persist successful results transactionally later.
  */
 public function executeVerifiedBatch(array $jobs):array {
  if($jobs===[] || count($jobs)>50 || !array_is_list($jobs))throw new \InvalidArgumentException('INVALID_BATCH_SIZE');
  $seen=[];$results=[];$ok=0;$failed=0;
  foreach($jobs as $index=>$job){
   if(!is_array($job)||!isset($job['job_id'],$job['service'],$job['input'])
    ||!is_string($job['job_id'])||!preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$job['job_id'])
    ||!is_string($job['service'])||!is_array($job['input'])
   )throw new \InvalidArgumentException('INVALID_BATCH_JOB:'.$index);
   if(isset($seen[$job['job_id']]))throw new \InvalidArgumentException('DUPLICATE_JOB_ID');
   $seen[$job['job_id']]=true;
   if(array_diff(array_keys($job),['job_id','service','input','fixture']))throw new \InvalidArgumentException('UNKNOWN_BATCH_JOB_FIELD');
   if(array_key_exists('fixture',$job) && !is_array($job['fixture']) && $job['fixture']!==null)throw new \InvalidArgumentException('INVALID_BATCH_FIXTURE');
  }
  foreach($jobs as $job){
   try {
    $value=$this->executeVerified($job['service'],$job['input'],$job['fixture']??null);
    $results[]=['job_id'=>$job['job_id'],'service'=>$job['service'],'status'=>'SUCCEEDED','result'=>$value];$ok++;
   }catch(\InvalidArgumentException|\DomainException|\LogicException $e){
    // Never disclose arbitrary exception text, inputs or fixture data in batch response.
    $code=$e->getMessage();
    if(!preg_match('/^[A-Z_]+(?::[a-zA-Z0-9_]+)?$/D',$code))$code='SERVICE_EXECUTION_REJECTED';
    $results[]=['job_id'=>$job['job_id'],'service'=>$job['service'],'status'=>'REJECTED','error'=>$code];$failed++;
   }
  }
  return ['execution_kind'=>'VERIFIED_OFFLINE_BATCH','billable'=>false,'total'=>count($jobs),'succeeded'=>$ok,'rejected'=>$failed,'jobs'=>$results];
 }
 /** Offline metric evaluation requires explicit snapshots and cannot send alerts. */
 public function evaluateMonitoring(array $rules,array $current,array $previous=[]):array {
  if(!isset($this->services['monitoring']))throw new \DomainException('MONITORING_UNAVAILABLE');
  return OfflineResultMetadata::attach(LocalMonitoringEvaluator::evaluate($rules,$current,$previous)+['output_contract'=>$this->services['monitoring']['output_contract']],'MONITORING_SNAPSHOT');
 }
 /** Evaluate an ordered history of supplied snapshots; no external collection or alerts. */
 public function evaluateMonitoringTimeline(array $rules,array $snapshots):array {
  if(!isset($this->services['monitoring']))throw new \DomainException('MONITORING_UNAVAILABLE');
  return OfflineResultMetadata::attach(LocalMonitoringTimeline::evaluate($rules,$snapshots)+['output_contract'=>$this->services['monitoring']['output_contract']],'MONITORING_TIMELINE');
 }
 /** Render a validated, explicitly supplied report to an escaped HTML preview. */
 public function renderReport(string $reportId,array $record):array {
  if(!isset($this->services['reports']))throw new \DomainException('REPORTS_UNAVAILABLE');
  return OfflineResultMetadata::attach(LocalReportRenderer::render($reportId,$record)+['output_contract'=>$this->services['reports']['output_contract']],'REPORT_PREVIEW');
 }
 /** Export supplied report sections to CSV without saving data or charging a wallet. */
 public function exportReportCsv(string $reportId,array $record):array {
  if(!isset($this->services['reports']))throw new \DomainException('REPORTS_UNAVAILABLE');
  return OfflineResultMetadata::attach(LocalReportCsvExporter::export($reportId,$record)+['output_contract'=>$this->services['reports']['output_contract']],'REPORT_CSV_EXPORT');
 }
 /** Cross-page B20 evidence from explicitly supplied text snapshots, never a remote crawl. */
 public function evaluateDuplicateContent(string $targetUrl,string $targetText,array $pages):array {
  if(!isset($this->services['content_gaps']))throw new \DomainException('CONTENT_GAPS_UNAVAILABLE');
  return OfflineResultMetadata::attach(LocalDuplicateContentEvaluator::compare($targetUrl,$targetText,$pages),'DUPLICATE_CONTENT_SNAPSHOT');
 }
 /** Analyze explicitly supplied keyword targets without claiming measured rankings. */
 public function evaluateCannibalization(array $pages):array {
  if(!isset($this->services['content_gaps']))throw new \DomainException('CONTENT_GAPS_UNAVAILABLE');
  return OfflineResultMetadata::attach(LocalCannibalizationEvaluator::evaluate($pages)+['output_contract'=>$this->services['content_gaps']['output_contract']],'CANNIBALIZATION_SNAPSHOT');
 }
 /** Compare caller-provided keyword sets; no crawl or third-party API. */
 public function evaluateContentGaps(string $targetUrl,array $targetKeywords,array $competitorSnapshots):array {
  if(!isset($this->services['content_gaps']))throw new \DomainException('CONTENT_GAPS_UNAVAILABLE');
  return OfflineResultMetadata::attach(LocalContentGapEvaluator::evaluate($targetUrl,$targetKeywords,$competitorSnapshots)+['output_contract'=>$this->services['content_gaps']['output_contract']],'CONTENT_GAP_SNAPSHOT');
 }
 /** Site-level link graph from authorized caller-supplied snapshots; no crawling. */
 public function evaluateSiteInternalLinks(array $pages):array {
  if(!isset($this->services['internal_linking']))throw new \DomainException('INTERNAL_LINKING_UNAVAILABLE');
  return OfflineResultMetadata::attach(\AIVisiory\Seo\SiteInternalLinkGraph::analyze($pages)+['output_contract'=>$this->services['internal_linking']['output_contract']],'INTERNAL_LINK_GRAPH_SNAPSHOT');
 }
 public function executeLocal(string $id,array $input):array {
  $service=$this->services[$id]??null;
  if($service===null)throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  if($id==='decline_detection'){require_once __DIR__.'/../ServiceWorkbench/ServiceInputProtocol.php';\AIVisiory\ServiceWorkbench\ServiceInputProtocol::validateSuppliedData($input);}
  foreach($service['inputs'] as $field){if(!array_key_exists($field,$input)||$input[$field]===null||$input[$field]===''||$input[$field]===[])throw new \InvalidArgumentException('MISSING_INPUT:'.$field);}
  if(in_array($id,LocalPageAnalyzer::SUPPORTED,true))return OfflineResultMetadata::attach(LocalPageAnalyzer::run($id,$input)+['output_contract'=>$service['output_contract']],'LOCAL_PAGE_ANALYZER');
  if(in_array($id,LocalDataProcessors::SUPPORTED,true))return OfflineResultMetadata::attach(LocalDataProcessors::run($id,$input)+['output_contract'=>$service['output_contract']],'LOCAL_DATA_PROCESSOR');
  if(in_array($id,LocalAdditionalProcessors::SUPPORTED,true))return OfflineResultMetadata::attach(LocalAdditionalProcessors::run($id,$input)+['output_contract'=>$service['output_contract']],'LOCAL_ADDITIONAL_PROCESSOR');
  if(in_array($id,LocalOperationalProcessors::SUPPORTED,true))return OfflineResultMetadata::attach(LocalOperationalProcessors::run($id,$input)+['output_contract'=>$service['output_contract']],'LOCAL_OPERATIONAL_PREPARATION');
  throw new \InvalidArgumentException('LOCAL_PROCESSOR_UNAVAILABLE');
 }
 /** Strict gateway for fixture-backed processors; never silently falls back to legacy unbound execution. */
 public function executeBound(string $id,array $input,array $fixture):array {
  $service=$this->services[$id]??null;
  if($service===null)throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  foreach($service['inputs'] as $field){
   if(!array_key_exists($field,$input)||$input[$field]===null||$input[$field]===''||$input[$field]===[])throw new \InvalidArgumentException('MISSING_INPUT:'.$field);
  }
  if(!in_array($id,['rank_tracking','competitor_analysis','pagespeed','backlinks'],true))throw new \InvalidArgumentException('BOUND_PROCESSOR_UNAVAILABLE');
  $result=OfflineEvidenceExecutors::runBound($id,$input,$fixture);
  return OfflineResultMetadata::attach($result+['output_contract'=>$service['output_contract'],'execution_kind'=>'BOUND_FIXTURE_PROCESSOR'],'BOUND_FIXTURE_PROCESSOR');
 }
 /**
  * Runs one documented DataForSEO response fixture through provider normalization
  * and the existing service contract. This never calls the provider or persists/
  * bills a result; output is explicitly DEMO for later acceptance tests.
  */
 public function executeDataForSeoFixture(string $id,string $operation,array $input,array $envelope):array {
  $service=$this->services[$id]??throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  $requiredOperation=match($id){
   'rank_tracking'=>'organic_serp',
   'backlinks'=>'backlinks_summary',
   'keyword_recommendations'=>'keyword_ideas',
   default=>throw new \InvalidArgumentException('DATAFORSEO_SERVICE_MAPPING_UNAVAILABLE'),
  };
  if($operation!==$requiredOperation)throw new \InvalidArgumentException('DATAFORSEO_OPERATION_SERVICE_MISMATCH');
  foreach($service['inputs'] as $field){
   if(!array_key_exists($field,$input)||$input[$field]===null||$input[$field]===''||$input[$field]===[])throw new \InvalidArgumentException('MISSING_INPUT:'.$field);
  }
  $providerInput=match($id){
   'rank_tracking'=>['keyword'=>$input['keyword'],'location_name'=>$input['location']],
   'backlinks'=>['target'=>$input['domain_or_url']],
   'keyword_recommendations'=>['keywords'=>[$input['topic']]],
  };
  $prepared=\AIVisiory\Platform\DataForSeoAdapter::prepare($operation,$providerInput);
  $normalized=\AIVisiory\Platform\DataForSeoAdapter::normalize($operation,$envelope);
  if(!$normalized['ok'])return OfflineResultMetadata::attach([
   'service'=>$id,'status'=>'DEMO_ERROR','source'=>'DATAFORSEO_FIXTURE','provider_request'=>$prepared,
   'execution_kind'=>'PROVIDER_FIXTURE_ADAPTER','output_contract'=>$service['output_contract'],
   'provider_error'=>$normalized['error'],'fixture_only'=>true,'billing_eligible'=>false,
   'customer_charge_usd'=>null,'observed_at'=>null,
  ],'DATAFORSEO_PROVIDER_FIXTURE');
  \AIVisiory\Platform\DataForSeoAdapter::assertFixtureBinding($prepared['body'][0],$envelope);
  $result=match($id){
   'rank_tracking'=>['keyword'=>trim((string)$input['keyword']),'location'=>trim((string)$input['location']),'observations'=>$normalized['items'],'count'=>count($normalized['items'])],
   'backlinks'=>['domain_or_url'=>trim((string)$input['domain_or_url']),'total_backlinks'=>$normalized['summary']['backlinks']??null,'referring_domains'=>$normalized['summary']['referring_domains']??null,'referring_main_domains'=>$normalized['summary']['referring_main_domains']??null,'provider_summary'=>$normalized['summary']],
   'keyword_recommendations'=>['url'=>(string)$input['url'],'topic'=>(string)$input['topic'],'keywords'=>$normalized['items'],'source_provenance'=>['provider'=>'DataForSEO Keyword Ideas','task_id'=>$normalized['task_id'],'status'=>'DEMO']],
  };
  return OfflineResultMetadata::attach([
   'service'=>$id,'status'=>'DEMO_NOT_LIVE','source'=>'DATAFORSEO_FIXTURE',
   'execution_kind'=>'PROVIDER_FIXTURE_ADAPTER','output_contract'=>$service['output_contract'],
   'result'=>$result,'provider_request'=>$prepared,'evidence'=>[['provider'=>'dataforseo','operation'=>$normalized['operation'],'task_id'=>$normalized['task_id'],'origin'=>'SYNTHETIC_PROVIDER_FIXTURE']],
   'fixture_only'=>true,'reported_provider_cost_usd'=>0.0,'customer_charge_usd'=>null,
   'billing_eligible'=>false,'observed_at'=>null,'limits'=>$normalized['limits'],
  ],'DATAFORSEO_PROVIDER_FIXTURE');
 }
 /** Full deterministic path: allowlisted fixture transport → adapter → service contract. */
 public function executeDataForSeoMock(string $id,array $input,?\AIVisiory\Platform\OfflineProviderTransport $transport=null):array {
  $spec=match($id){
   'rank_tracking'=>['organic_serp','dataforseo.google_organic_serp_live'],
   'backlinks'=>['backlinks_summary','dataforseo.backlinks_summary_live'],
   'keyword_recommendations'=>['keyword_ideas','dataforseo.keyword_ideas_live'],
   default=>throw new \InvalidArgumentException('DATAFORSEO_SERVICE_MAPPING_UNAVAILABLE'),
  };
  $transport??=new \AIVisiory\Platform\OfflineProviderTransport();
  $mock=$transport->request($spec[1]);
  $result=$this->executeDataForSeoFixture($id,$spec[0],$input,$mock['body']);
  $result['provider_http_status']=$mock['http_status'];
  $result['network_called']=$mock['network_called'];
  return $result;
 }
 /** DataForSEO AI visibility target metrics fixture; never claims prompt-level model citations. */
 public function executeAiMentionsTargetMetricsMock(array $input,?\AIVisiory\Platform\OfflineProviderTransport $transport=null):array {
  $service=$this->services['ai_mentions']??throw new \DomainException('AI_MENTIONS_UNAVAILABLE');
  foreach($service['inputs'] as $field)if(!array_key_exists($field,$input)||$input[$field]===null||$input[$field]===''||$input[$field]===[])throw new \InvalidArgumentException('MISSING_INPUT:'.$field);
  $entity=$input['entity'];
  if(!is_string($entity)||trim($entity)===''||strlen($entity)>253)throw new \InvalidArgumentException('INVALID_MENTION_ENTITY');
  if(!is_array($input['prompts'])||!array_is_list($input['prompts'])||count($input['prompts'])>50)throw new \InvalidArgumentException('INVALID_MENTION_PROMPTS');
  foreach($input['prompts'] as $prompt)if(!is_string($prompt)||trim($prompt)===''||strlen($prompt)>1000)throw new \InvalidArgumentException('INVALID_MENTION_PROMPT');
  $entity=trim($entity);
  $target=preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z]{2,63}$/Di',$entity)
   ?['domain'=>strtolower(rtrim($entity,'.')),'search_filter'=>'include']
   :['keyword'=>$entity,'search_filter'=>'include'];
  $providerInput=['target'=>[$target],'platform'=>'google'];
  $prepared=\AIVisiory\Platform\DataForSeoAdapter::prepare('llm_mentions',$providerInput);
  $transport??=new \AIVisiory\Platform\OfflineProviderTransport();
  $mock=$transport->request('dataforseo.ai_mentions_target_metrics_live');
  $normalized=\AIVisiory\Platform\DataForSeoAdapter::normalize('llm_mentions',$mock['body']);
  if(!$normalized['ok'])return OfflineResultMetadata::attach(['service'=>'ai_mentions','status'=>'DEMO_ERROR','provider_error'=>$normalized['error'],'fixture_only'=>true,'network_called'=>false,'billing_eligible'=>false,'service_contract_completed'=>false],'DATAFORSEO_AI_MENTIONS_FIXTURE');
  \AIVisiory\Platform\DataForSeoAdapter::assertFixtureBinding($prepared['body'][0],$mock['body']);
  return OfflineResultMetadata::attach([
   'service'=>'ai_mentions','status'=>'DEMO_NOT_LIVE','source'=>'DATAFORSEO_AI_MENTIONS_FIXTURE',
   'execution_kind'=>'PROVIDER_FIXTURE_ADAPTER','output_contract'=>$service['output_contract'],
   'result_kind'=>'AGGREGATED_TARGET_METRICS','service_contract_completed'=>false,
   'result'=>['entity'=>$entity,'provider_metrics'=>$normalized['items'],'summary'=>$normalized['summary'],'prompt_samples_received'=>count($input['prompts']),'prompt_level_observations'=>[], 'limits'=>$normalized['limits']],
   'provider_request'=>$prepared,'evidence'=>[['provider'=>'dataforseo','operation'=>'dataforseo.ai_mentions_target_metrics_live','task_id'=>$normalized['task_id'],'origin'=>'SYNTHETIC_PROVIDER_FIXTURE']],
   'fixture_only'=>true,'network_called'=>false,'provider_called'=>false,'reported_provider_cost_usd'=>0.0,
   'customer_charge_usd'=>null,'billing_eligible'=>false,'money_moved'=>false,
  ],'DATAFORSEO_AI_MENTIONS_FIXTURE');
 }
 /** PayPal request/response mapping over synthetic fixtures. Does not touch a wallet or payment account. */
 public function executePayPalTopUpMock(int $topupId,string $amountUsd,?\AIVisiory\Platform\OfflineProviderTransport $transport=null):array {
  $cents=\AIVisiory\Finance\WalletTopUpRepository::amount($amountUsd);
  return OfflineResultMetadata::attach(\AIVisiory\Finance\PayPalOfflineContract::mockCheckout($topupId,$cents,$transport),'PAYPAL_CHECKOUT_FIXTURE');
 }
 /** PageSpeed API response fixture bound to one requested URL; no API request occurs. */
 public function executePageSpeedMock(array $input,?\AIVisiory\Platform\OfflineProviderTransport $transport=null):array {
  if(!isset($this->services['pagespeed']))throw new \DomainException('PAGESPEED_UNAVAILABLE');
  $url=$input['url']??null;
  if(!is_string($url)||strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)||parse_url($url,PHP_URL_USER)!==null||parse_url($url,PHP_URL_PASS)!==null)throw new \InvalidArgumentException('INVALID_URL');
  $transport??=new \AIVisiory\Platform\OfflineProviderTransport();
  $mock=$transport->request('google.pagespeed_run');
  $fixture=$mock['body'];
  if(($fixture['lighthouseResult']['requestedUrl']??null)!==$url)throw new \DomainException('PAGESPEED_FIXTURE_SUBJECT_MISMATCH');
  $fixture['source']='MOCK_FIXTURE';
  $fixture['binding']=['service'=>'pagespeed','url'=>$url];
  $result=$this->executeVerified('pagespeed',$input,$fixture);
  $result['fixture_only']=true;
  $result['network_called']=$mock['network_called'];
  $result['billing_eligible']=false;
  return OfflineResultMetadata::attach($result,'PAGESPEED_FIXTURE');
 }
 /** GSC/GA4 result fixture → the same metric normalization and service schema, never OAuth/network. */
 public function executeGoogleMetricsMock(string $id,array $input,?\AIVisiory\Platform\OfflineProviderTransport $transport=null):array {
  $service=$this->services[$id]??throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  $type=match($id){'gsc'=>'GSC','ga4'=>'GA4',default=>throw new \InvalidArgumentException('GOOGLE_SERVICE_MAPPING_UNAVAILABLE')};
  foreach($service['inputs'] as $field){
   if(!array_key_exists($field,$input)||$input[$field]===null||$input[$field]===''||$input[$field]===[])throw new \InvalidArgumentException('MISSING_INPUT:'.$field);
  }
  if(!is_string($input['oauth_property'])||strlen($input['oauth_property'])>512)throw new \InvalidArgumentException('INVALID_GOOGLE_RESOURCE');
  $transport??=new \AIVisiory\Platform\OfflineProviderTransport();
  $mock=$transport->request($type==='GSC'?'google.gsc_search_analytics':'google.ga4_run_report');
  $normalized=\AIVisiory\Google\OfflineGoogleMetricsAdapter::normalize($type,$mock['body']);
  if(!$normalized['ok'])return OfflineResultMetadata::attach([
   'service'=>$id,'status'=>'DEMO_ERROR','source'=>'GOOGLE_FIXTURE',
   'execution_kind'=>'PROVIDER_FIXTURE_ADAPTER','output_contract'=>$service['output_contract'],
   'provider_error'=>$normalized['error'],'fixture_only'=>true,'network_called'=>false,'billing_eligible'=>false,
  ],'GOOGLE_METRICS_FIXTURE');
  return OfflineResultMetadata::attach([
   'service'=>$id,'status'=>'DEMO_NOT_LIVE','source'=>'GOOGLE_FIXTURE',
   'execution_kind'=>'PROVIDER_FIXTURE_ADAPTER','output_contract'=>$service['output_contract'],
   'result'=>$normalized,'evidence'=>[['provider'=>'google','source'=>$type,'origin'=>'SYNTHETIC_PROVIDER_FIXTURE']],
   'fixture_only'=>true,'network_called'=>false,'billing_eligible'=>false,
  ],'GOOGLE_METRICS_FIXTURE');
 }
 /** Page-scoped Search Analytics query fixture with exact resource binding. */
 public function executeGoogleQueryMock(array $input,?\AIVisiory\Platform\OfflineProviderTransport $transport=null):array {
  $service=$this->services['gsc_queries']??throw new \DomainException('GSC_QUERIES_UNAVAILABLE');
  foreach($service['inputs'] as $field)if(!is_string($input[$field]??null)||trim($input[$field])==='')throw new \InvalidArgumentException('MISSING_INPUT:'.$field);
  if(strlen($input['oauth'])>512)throw new \InvalidArgumentException('INVALID_GOOGLE_RESOURCE');
  $transport??=new \AIVisiory\Platform\OfflineProviderTransport();
  $mock=$transport->request('google.gsc_query_analytics');$fixture=$mock['body'];
  $start=$fixture['_fixture']['start_date']??null;$end=$fixture['_fixture']['end_date']??null;
  if(!is_string($start)||!is_string($end))throw new \UnexpectedValueException('GSC_FIXTURE_PERIOD_REQUIRED');
  $request=\AIVisiory\Google\OfflineGoogleMetricsAdapter::prepareQueryRequest($input['url'],$start,$end);
  $normalized=\AIVisiory\Google\OfflineGoogleMetricsAdapter::normalizeQueries($fixture,$input['url']);
  if(!$normalized['ok'])return OfflineResultMetadata::attach(['service'=>'gsc_queries','status'=>'DEMO_ERROR','provider_error'=>$normalized['error'],'fixture_only'=>true,'network_called'=>false,'billing_eligible'=>false],'GSC_QUERY_FIXTURE');
  return OfflineResultMetadata::attach([
   'service'=>'gsc_queries','status'=>'DEMO_NOT_LIVE','source'=>'GOOGLE_GSC_QUERY_FIXTURE',
   'execution_kind'=>'PROVIDER_FIXTURE_ADAPTER','output_contract'=>$service['output_contract'],
   'result'=>['url'=>$normalized['url'],'period'=>$normalized['period'],'clicks'=>$normalized['clicks'],'impressions'=>$normalized['impressions'],'ctr'=>$normalized['ctr_percent'],'position'=>$normalized['position'],'queries'=>$normalized['queries']],
   'provider_request'=>$request,'evidence'=>[['provider'=>'google_gsc','origin'=>'SYNTHETIC_PROVIDER_FIXTURE']],
   'fixture_only'=>true,'network_called'=>false,'billing_eligible'=>false,'limits'=>$normalized['limits'],
  ],'GSC_QUERY_FIXTURE');
 }
 /** Provider-envelope normalization for AI-capable services; this is an intermediate, not a service verdict. */
 public function executeAiProviderMock(string $id,array $prepared,string $provider='groq',string $case='success',?\AIVisiory\Platform\OfflineProviderTransport $transport=null):array {
  $service=$this->services[$id]??throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  if(!in_array($id,\AIVisiory\AI\OfflineAIService::SUPPORTED,true))throw new \InvalidArgumentException('AI_PREPARATION_UNAVAILABLE');
  if($id==='ai_mentions')throw new \DomainException('AI_MENTIONS_REQUIRES_PLATFORM_SCOPED_SOURCE');
  if(($prepared['service_id']??null)!==$id||($prepared['execution_mode']??null)!=='OFFLINE_PREPARATION')throw new \InvalidArgumentException('AI_PREPARATION_SERVICE_MISMATCH');
  $normalized=\AIVisiory\AI\OfflineProviderFixtureAdapter::normalize($prepared,$provider,$case,$transport);
  $error=($normalized['status']??null)==='DEMO_ERROR';
  return OfflineResultMetadata::attach([
   'service'=>$id,'status'=>$error?'DEMO_ERROR':'DEMO_NOT_LIVE',
   'source'=>'AI_PROVIDER_FIXTURE','execution_kind'=>'AI_PROVIDER_ENVELOPE_NORMALIZATION',
   'output_contract'=>$service['output_contract'],'result_kind'=>'INTERMEDIATE_AI_FINDINGS',
   'service_contract_completed'=>false,'result'=>$normalized,
   'fixture_only'=>true,'provider_called'=>false,'network_called'=>false,'billing_eligible'=>false,
   'customer_charge_usd'=>null,
  ],'AI_PROVIDER_FIXTURE');
 }
 /** Evidence preparation → fixed AI response envelope normalization; still not a service verdict. */
 public function executePreparedAiProviderMock(string $id,array $facts,array $context=[],string $provider='groq',string $case='success',?\AIVisiory\Platform\OfflineProviderTransport $transport=null):array {
  $prepared=\AIVisiory\AI\OfflineAIService::prepare($id,$facts,$context);
  return $this->executeAiProviderMock($id,$prepared,$provider,$case,$transport);
 }
 public function execute(string $id,array $input,array $fixture):array {
  $service=$this->services[$id]??null;
  if($service===null)throw new \InvalidArgumentException('UNKNOWN_SERVICE');
  foreach($service['inputs'] as $field){
   if(!array_key_exists($field,$input)||$input[$field]===null||$input[$field]===''||$input[$field]===[])throw new \InvalidArgumentException('MISSING_INPUT:'.$field);
  }
  if(($fixture['source']??null)!=='MOCK_FIXTURE')throw new \InvalidArgumentException('MOCK_SOURCE_REQUIRED');
  if(in_array($id,['rank_tracking','competitor_analysis','pagespeed','backlinks'],true)){
   $result=OfflineEvidenceExecutors::run($id,$input,$fixture);
   return OfflineResultMetadata::attach($result+['output_contract'=>$service['output_contract'],'execution_kind'=>'FIXTURE_PROCESSOR'],'FIXTURE_PROCESSOR');
  }
  // For unimplemented service algorithms, only validate and deliver explicit fixture evidence.
  // Never manufacture a finding, metric, recommendation or provider observation.
  $payload=$fixture['output']??null;
  if(!is_array($payload)||array_is_list($payload)||$payload===[])throw new \InvalidArgumentException('MISSING_FIXTURE_OUTPUT');
  if(($fixture['output_contract']??null)!==$service['output_contract'])throw new \InvalidArgumentException('OUTPUT_CONTRACT_MISMATCH');
  if(isset($payload['source'])||isset($payload['status'])||isset($payload['observed_at']))throw new \InvalidArgumentException('RESERVED_OUTPUT_FIELDS');
  return OfflineResultMetadata::attach(['service'=>$id,'source'=>'MOCK_FIXTURE','status'=>'DEMO_NOT_LIVE','observed_at'=>null,'execution_kind'=>'FIXTURE_REPLAY_ONLY','output_contract'=>$service['output_contract'],'result'=>$payload,'fixture_only'=>true],'FIXTURE_REPLAY_ONLY');
 }
}
