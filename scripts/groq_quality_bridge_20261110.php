<?php
declare(strict_types=1);
require_once __DIR__.'/groq_recommendation_detail_20261111.php';require_once __DIR__.'/../src/AI/OfflineAIService.php';require_once __DIR__.'/../src/AI/ProviderRequestBuilder.php';require_once __DIR__.'/../src/AI/GroqFixtureReview.php';
use AIVisiory\AI\{OfflineAIService,ProviderRequestBuilder,GroqFixtureReview,AIInputPrivacy};
/** Synthetic operator benchmark only. Never connects to network, database or customer wallets. */
final class GroqQualityProbe {
 public const SUITE_VERSION='groq-quality-scoped-20261111';
 public const MODEL='openai/gpt-oss-120b',TOKENS=512;
 public static function reason(Throwable $error):string {
  $message=$error->getMessage();$known=['QUALITY_DETAIL_REQUIRED','QUALITY_CONTENT_TARGET_REQUIRED','QUALITY_INTENT_VERIFICATION_REQUIRED','QUALITY_UNSUPPORTED_CAMPAIGN_CONTEXT','QUALITY_CTR_VERIFICATION_REQUIRED','QUALITY_CTR_SOURCE_CONFIRMATION_REQUIRED','QUALITY_VERIFICATION_LOCALE_REQUIRED','CLIENT_CHAIN_REJECTED','CLIENT_CHAIN_REQUEST_ID_REQUIRED','CLIENT_CHAIN_EMPTY_EVIDENCE','QUALITY_TOKEN_CAP_EXCEEDED','QUALITY_FINDING_COUNT','QUALITY_ORACLE_MISMATCH','QUALITY_EVIDENCE_COVERAGE','QUALITY_LOCALE_INSTRUCTION','INCOMPLETE_RESPONSE','MODEL_MISMATCH','INVALID_USAGE','INCONSISTENT_USAGE','MISSING_USAGE','GROQ_ERROR_RESPONSE','INVALID_CHOICES','INVALID_GROQ_JSON','INVALID_GROQ_ENVELOPE','NOT_CHAT_COMPLETION'];
  if(in_array($message,$known,true))return $message;
  return ['Invalid finding'=>'INVALID_FINDING','Invalid confidence'=>'INVALID_CONFIDENCE','Invalid recommendation'=>'INVALID_RECOMMENDATION','Invalid verification_method'=>'INVALID_VERIFICATION_METHOD','Unknown evidence reference'=>'UNKNOWN_EVIDENCE_REFERENCE','Missing evidence references'=>'MISSING_EVIDENCE_REFERENCES','Invalid JSON'=>'INVALID_MODEL_JSON'][$message]??'UNCLASSIFIED_CONTRACT_FAILURE';
 }
 public static function cases():array{return json_decode(file_get_contents(__DIR__.'/../tests/fixtures/groq_quality_20261110/cases.json'),true,64,JSON_THROW_ON_ERROR)['cases'];}
 public static function rules():array{return json_decode(file_get_contents(__DIR__.'/../tests/fixtures/groq_quality_20261111/rules.json'),true,64,JSON_THROW_ON_ERROR)['cases'];}
 public static function prepare(string $service,string $lang,string $scenario):array {
  $cases=self::cases();if(!isset($cases[$service])||!in_array($lang,['en','ru','uk'],true)||!in_array($scenario,['positive','negative','no_evidence'],true))throw new InvalidArgumentException('INVALID_QUALITY_CASE');
  $prepared=OfflineAIService::prepare($service,$scenario==='positive'?$cases[$service]['facts']:($scenario==='negative'?self::rules()[$service]['negative_facts']:[]),['language'=>$lang,'objective'=>'Review synthetic observations only; source is not independently verified.']);
  $request=ProviderRequestBuilder::build($prepared,['status'=>'OFFLINE_PREFLIGHT_ONLY','can_execute'=>false,'service_id'=>$service,'provider'=>'groq','model'=>self::MODEL,'max_output_tokens'=>self::TOKENS]);
  $body=$request['body'];$body['max_tokens']=self::TOKENS;$body['reasoning_effort']='low';$body['stream']=false;
  $prefix=['en'=>'Review','ru'=>'Проверьте','uk'=>'Перевірте'][$lang];
  $body['messages'][0]['content'].=' Service task: '.self::rules()[$service]['instruction'].' This is a synthetic evidence review, not a forecast. Return at most one finding and only if the stated condition holds. The only permitted finding label for this task is '.$cases[$service]['expected_finding'].'. If facts are absent or the condition does not hold, return {"findings":[]}. Use LOW confidence because source authenticity is not verified. Cite all supplied fields required by the task condition. Never invent metrics, rankings, revenue, citations or third-party results. Recommendation and verification_method must use the requested language; start recommendation with '.$prefix.'.';
  if($service==='ctr_opportunities'&&$scenario==='positive'&&$lang!=='en'){$v=$lang==='ru'?'Повторно проверьте':'Повторно перевірте';$body['messages'][0]['content'].=' Start verification_method with '.$v.'. Write its narrative in the requested language; keep only field names and arithmetic in English, never English sentences.';}
  return ['prepared'=>$prepared,'body'=>$body];
 }
 public static function evaluateClient(string $service,string $lang,string $scenario,array $response):array {
  $out=self::evaluate($service,$lang,$scenario,$response);
  if($scenario==='positive')foreach($out['findings'] as $finding)GroqRecommendationDetail::validate($service,$lang,$finding);
  if($scenario==='no_evidence')throw new InvalidArgumentException('CLIENT_CHAIN_EMPTY_EVIDENCE');
  require_once __DIR__.'/../src/AI/GroqWorkbenchAdapter.php';require_once __DIR__.'/../src/ServiceWorkbench/View.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
  $facts=self::prepare($service,$lang,$scenario)['prepared']['facts'];$digest=\AIVisiory\AI\GroqWorkbenchAdapter::inputDigest($service,$facts,$lang);
  $raw=json_encode($response,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  $import=\AIVisiory\AI\GroqWorkbenchAdapter::fromEnvelope($service,$facts,gmdate('Y-m-d\TH:i:s\Z'),$raw,$digest,$lang);
  $result=\AIVisiory\ServiceWorkbench\Executor::run($service,$import['data'],7,$lang);
  $receipt=$result['detail']['groq_import_receipt'];$expected=$scenario==='positive'?1:0;
  if(count($result['recommendations'])!==$expected||$result['source']!=='USER_IMPORTED_AI_OBSERVATIONS'||$import['source_verified']||$import['billing_enabled']||$import['provider_called']||$receipt['input_sha256']!==$digest)throw new InvalidArgumentException('CLIENT_CHAIN_REJECTED');
  $saved=['id'=>7,'created_at'=>gmdate('Y-m-d H:i:s'),'result'=>$result];$html=\AIVisiory\ServiceWorkbench\View::render($saved,$lang);
  foreach($out['findings'] as $finding)foreach(['recommendation','verification_method'] as $field)if(!str_contains($html,htmlspecialchars($finding[$field],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')))throw new InvalidArgumentException('CLIENT_CHAIN_REJECTED');
  $pdf=\AIVisiory\ServiceWorkbench\Pdf::render($saved,$lang);if(!str_starts_with($pdf,'%PDF-'))throw new InvalidArgumentException('CLIENT_CHAIN_REJECTED');
  $requestId=$receipt['provider_request_id_sha256']??null;if(!is_string($requestId)||!preg_match('/^[a-f0-9]{64}$/D',$requestId))throw new InvalidArgumentException('CLIENT_CHAIN_REQUEST_ID_REQUIRED');
  $out['client_chain']=['status'=>'PASS','service'=>$service,'language'=>$lang,'scenario'=>$scenario,'input_sha256'=>$digest,'response_sha256'=>$receipt['response_sha256'],'provider_request_id_sha256'=>$requestId,'recommendations'=>$expected,'source'=>$result['source'],'html_checked'=>true,'pdf_sha256'=>hash('sha256',$pdf),'pdf_bytes'=>strlen($pdf),'response_representation'=>'DECODED_PROVIDER_JSON_REENCODED','database_saved'=>false,'source_verified'=>false,'customer_charge_allowed'=>false,'manual_pdf_acceptance'=>false];
  return $out;
 }
 public static function evaluate(string $service,string $lang,string $scenario,array $response):array {
  $case=self::cases()[$service]??throw new InvalidArgumentException('INVALID_QUALITY_CASE');$prepared=self::prepare($service,$lang,$scenario)['prepared'];
  $review=GroqFixtureReview::review($prepared,self::MODEL,json_encode($response,JSON_THROW_ON_ERROR));$findings=$review['normalized']['findings'];
  if($review['usage']['completion_tokens']>self::TOKENS)throw new InvalidArgumentException('QUALITY_TOKEN_CAP_EXCEEDED');
  if(count($findings)!==($scenario==='positive'?1:0))throw new InvalidArgumentException('QUALITY_FINDING_COUNT');
  if($scenario==='positive'){
   $f=$findings[0];if($f['finding']!==$case['expected_finding']||$f['confidence']!=='LOW')throw new InvalidArgumentException('QUALITY_ORACLE_MISMATCH');
   $expected=array_map(static fn($i)=>'fact_'.$i,array_keys($case['facts']));$refs=$f['evidence_refs'];sort($expected);sort($refs);if($refs!==$expected)throw new InvalidArgumentException('QUALITY_EVIDENCE_COVERAGE');
   $prefix=['en'=>'Review','ru'=>'Проверьте','uk'=>'Перевірте'][$lang];if(!str_starts_with($f['recommendation'],$prefix))throw new InvalidArgumentException('QUALITY_LOCALE_INSTRUCTION');
  }
  $redactions=[];foreach($findings as &$f)foreach(['finding','recommendation','verification_method'] as $key){$clean=AIInputPrivacy::sanitize(mb_strcut($f[$key],0,1900,'UTF-8'));$f[$key]=$clean['value'];$redactions=array_merge($redactions,$clean['redactions']);}unset($f);
  return ['suite_version'=>self::SUITE_VERSION,'status'=>'PASS','service'=>$service,'language'=>$lang,'scenario'=>$scenario,'usage'=>$review['usage'],'findings'=>$findings,'redactions'=>array_values(array_unique($redactions)),'manual_semantic_review_required'=>true,'source_truth_verified'=>false,'product_integration_accepted'=>false];
 }
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
 try{$raw=stream_get_contents(STDIN,262145);if(strlen($raw)>262144)throw new InvalidArgumentException('QUALITY_INPUT_LIMIT');$r=json_decode($raw,true,64,JSON_THROW_ON_ERROR);if(!is_array($r)||!is_string($r['action']??null))throw new InvalidArgumentException('INVALID_QUALITY_REQUEST');
  $service=$r['service']??'';$lang=$r['language']??'';$scenario=$r['scenario']??'';if(!is_string($service)||!is_string($lang)||!is_string($scenario))throw new InvalidArgumentException('INVALID_QUALITY_REQUEST');
  if($r['action']==='prepare')$out=GroqQualityProbe::prepare($service,$lang,$scenario)['body'];elseif($r['action']==='evaluate_client'&&is_array($r['response']??null)){
   $out=GroqQualityProbe::evaluateClient($service,$lang,$scenario,$r['response']);$dir=__DIR__.'/../verification/groq-client-actions';
   if(is_link($dir)||is_file(dirname($dir).'/receipt.json'))throw new InvalidArgumentException('CLIENT_CHAIN_REJECTED');
   if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('CLIENT_CHAIN_REJECTED');
   $file=$dir.'/'.$service.'-'.$lang.'-'.$scenario.'.json';$handle=fopen($file,'x');if(!$handle)throw new RuntimeException('CLIENT_CHAIN_REJECTED');try{fwrite($handle,json_encode($out['client_chain'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n");}finally{fclose($handle);}
  }elseif($r['action']==='evaluate'&&is_array($r['response']??null))$out=GroqQualityProbe::evaluate($service,$lang,$scenario,$r['response']);else throw new InvalidArgumentException('INVALID_QUALITY_ACTION');echo json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }catch(Throwable $e){
  if(($r['action']??null)==='evaluate_client'&&in_array(GroqQualityProbe::reason($e),['QUALITY_DETAIL_REQUIRED','QUALITY_CONTENT_TARGET_REQUIRED','QUALITY_INTENT_VERIFICATION_REQUIRED','QUALITY_UNSUPPORTED_CAMPAIGN_CONTEXT','QUALITY_CTR_VERIFICATION_REQUIRED','QUALITY_CTR_SOURCE_CONFIRMATION_REQUIRED'],true)){
   try{$review=GroqQualityProbe::evaluate($service,$lang,$scenario,$r['response']);$dir=__DIR__.'/../verification/groq-client-actions';if(is_link($dir)||is_file(dirname($dir).'/receipt.json'))throw new RuntimeException('SEALED_OUTPUT');if(!is_dir($dir)&&!mkdir($dir,0755,true))throw new RuntimeException('OUTPUT_UNAVAILABLE');$file=$dir.'/'.$service.'-'.$lang.'-'.$scenario.'-quality-failure.json';$h=fopen($file,'x');if(!$h)throw new RuntimeException('OUTPUT_EXISTS');try{fwrite($h,json_encode(['status'=>'FAIL','service'=>$service,'language'=>$lang,'scenario'=>$scenario,'reason'=>GroqQualityProbe::reason($e),'findings'=>$review['findings'],'scope'=>'Sanitized finding for bounded quality review,not raw provider envelope'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n");}finally{fclose($h);}}catch(Throwable $ignored){}
  }
  echo json_encode(['status'=>'FAIL','code'=>'QUALITY_CONTRACT_REJECTED','reason'=>GroqQualityProbe::reason($e)],JSON_THROW_ON_ERROR);exit(1);}
}
