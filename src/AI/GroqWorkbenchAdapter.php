<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/GroqModelPolicy.php';
require_once __DIR__.'/GroqFixtureReview.php';require_once __DIR__.'/OfflineAIService.php';require_once __DIR__.'/GroqImportReceipt.php';require_once __DIR__.'/../ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Input,Analyses,Store};
/** Server-side imported-envelope adapter. Does not invoke Groq or enable customer billing. */
final class GroqWorkbenchAdapter {
 public const SERVICES=OfflineAIService::SUPPORTED,MODEL=GroqModelPolicy::FULL;
 private static function locale(string $lang):string{return match($lang){'en','ru','uk'=>$lang,'ua'=>'uk',default=>throw new \InvalidArgumentException('INVALID_IMPORT_LOCALE')};}
 private static function prepared(string $service,array $facts,string $lang):array {
  if(!in_array($service,self::SERVICES,true))throw new \InvalidArgumentException('UNSUPPORTED_GROQ_WORKBENCH_SERVICE');if(count($facts)<1||count($facts)>20)throw new \InvalidArgumentException('GROQ_WORKBENCH_FACT_LIMIT');
  return OfflineAIService::prepare($service,$facts,['language'=>self::locale($lang),'objective'=>'Review imported provider observations; no source verification or automatic application.']);
 }
 private static function digest(array $prepared):string{return hash('sha256',json_encode(['service'=>$prepared['service_id'],'language'=>$prepared['context']['language'],'facts'=>$prepared['facts']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));}
 public static function inputDigest(string $service,array $facts,string $lang='en'):string{return self::digest(self::prepared($service,$facts,$lang));}
 public static function fromEnvelope(string $service,array $facts,string $observedAt,string $raw,string $expectedInputDigest,string $lang='en',string $model=self::MODEL):array {
  if(!GroqModelPolicy::allowed($service,$model))throw new \InvalidArgumentException('INVALID_GROQ_MODEL');
  $lang=self::locale($lang);$prepared=self::prepared($service,$facts,$lang);$digest=self::digest($prepared);
  if(!preg_match('/^[a-f0-9]{64}$/D',$expectedInputDigest)||!hash_equals($digest,$expectedInputDigest))throw new \InvalidArgumentException('GROQ_INPUT_BINDING_MISMATCH');
  $at=Input::stamp($observedAt);$review=GroqFixtureReview::review($prepared,$model,$raw);$data=['observed_at'=>$at,'provider'=>'groq','model'=>$model,'facts'=>[],'suggestions'=>[],'_input_origin'=>'USER_IMPORTED'];
  foreach($prepared['facts'] as $i=>$f){$observation=$f['source'].' @'.$f['observed_at'].' '.$f['field'].' = '.json_encode($f['value'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$data['facts'][]=['id'=>'fact_'.$i,'observation'=>Input::text($observation,2000)];}
  $label=match($lang){'ru'=>'Проверка','uk'=>'Перевірка',default=>'Verification'};
  foreach($review['normalized']['findings'] as $finding){$clean=[];foreach(['finding','recommendation','verification_method'] as $key)$clean[$key]=AIInputPrivacy::sanitize($finding[$key])['value'];$data['suggestions'][]=['problem'=>Input::text($clean['finding'],2000),'suggested_content'=>Input::text($clean['recommendation']."\n\n".$label.': '.$clean['verification_method'],8000),'fact_ids'=>$finding['evidence_refs']];}
  $data['_groq_import']=['version'=>GroqImportReceipt::VERSION,'service_id'=>$service,'model'=>$model,'language'=>$lang,'input_sha256'=>$digest,'response_sha256'=>hash('sha256',$raw),'payload_sha256'=>GroqImportReceipt::payloadDigest($data),'reported_usage'=>$review['usage'],'independently_verified'=>false];
  $envelope=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
  if(array_key_exists('id',$envelope)){if(!is_string($envelope['id'])||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$envelope['id']))throw new \InvalidArgumentException('INVALID_GROQ_REQUEST_ID');$data['_groq_import']['provider_request_id_sha256']=hash('sha256',$envelope['id']);}
  Analyses::run($service,$data);return ['data'=>$data,'provider_called'=>false,'billing_enabled'=>false,'source_verified'=>false,'human_review_required'=>true];
 }
 public static function saveImported(\PDO $db,int $tenant,int $user,int $project,string $service,array $facts,string $observedAt,string $raw,string $expectedDigest,string $key,string $lang='en'):array {
  \AIVisiory\LocalAnalysis\LocalReportStore::project($db,$tenant,$user,$project);
  $import=self::fromEnvelope($service,$facts,$observedAt,$raw,$expectedDigest,$lang);return Store::save($db,$tenant,$user,$project,$service,$import['data'],$key,$lang);
 }
}
