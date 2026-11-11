<?php
declare(strict_types=1);
require_once __DIR__.'/../src/AI/OfflineAIService.php';require_once __DIR__.'/../src/AI/ProviderRequestBuilder.php';require_once __DIR__.'/../src/AI/GroqFixtureReview.php';
use AIVisiory\AI\{OfflineAIService,ProviderRequestBuilder,GroqFixtureReview,AIInputPrivacy};
/** Synthetic operator benchmark only. Never connects to network, database or customer wallets. */
final class GroqQualityProbe {
 public const SUITE_VERSION='groq-quality-scoped-20261111';
 public const MODEL='openai/gpt-oss-120b',TOKENS=512;
 public static function reason(Throwable $error):string {
  $message=$error->getMessage();$known=['QUALITY_TOKEN_CAP_EXCEEDED','QUALITY_FINDING_COUNT','QUALITY_ORACLE_MISMATCH','QUALITY_EVIDENCE_COVERAGE','QUALITY_LOCALE_INSTRUCTION','INCOMPLETE_RESPONSE','MODEL_MISMATCH','INVALID_USAGE','INCONSISTENT_USAGE','MISSING_USAGE','GROQ_ERROR_RESPONSE','INVALID_CHOICES','INVALID_GROQ_JSON','INVALID_GROQ_ENVELOPE','NOT_CHAT_COMPLETION'];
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
  return ['prepared'=>$prepared,'body'=>$body];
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
  if($r['action']==='prepare')$out=GroqQualityProbe::prepare($service,$lang,$scenario)['body'];elseif($r['action']==='evaluate'&&is_array($r['response']??null))$out=GroqQualityProbe::evaluate($service,$lang,$scenario,$r['response']);else throw new InvalidArgumentException('INVALID_QUALITY_ACTION');echo json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }catch(Throwable $e){echo json_encode(['status'=>'FAIL','code'=>'QUALITY_CONTRACT_REJECTED','reason'=>GroqQualityProbe::reason($e)],JSON_THROW_ON_ERROR);exit(1);}
}
