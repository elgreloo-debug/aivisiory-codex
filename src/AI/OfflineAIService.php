<?php
declare(strict_types=1);
namespace AIVisiory\AI;
require_once __DIR__.'/AIInputPrivacy.php';
/** Offline, evidence-bound AI preparation. No LLM inference or fabricated provider output. */
final class OfflineAIService {
 public const SUPPORTED=['content','keyword_recommendations','content_gaps','search_intent','ai_page_analysis','geo_readiness','ai_mentions','ctr_opportunities','action_plan'];
 private static function validStamp(string $text):bool {
  if(!preg_match('/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?(Z|[+-]\d{2}:\d{2})$/D',$text,$m)||(int)substr($text,0,4)<1)return false;
  $zone=$m[3];if($zone==='-00:00'||$zone!=='Z'&&((int)substr($zone,1,2)>14||(int)substr($zone,4,2)>59||(int)substr($zone,1,2)===14&&(int)substr($zone,4,2)!==0))return false;
  $canonical=$m[1].'.'.str_pad($m[2]??'',6,'0').($zone==='Z'?'+00:00':$zone);$date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.uP',$canonical);
  return $date!==false&&$date->format('Y-m-d\TH:i:s.uP')===$canonical;
 }
 public static function prepare(string $serviceId,array $facts,array $context=[]):array {
  if(!in_array($serviceId,self::SUPPORTED,true))throw new \InvalidArgumentException('Unsupported AI service');
  if(!array_is_list($facts))throw new \InvalidArgumentException('Invalid facts list');
  if(count($facts)>100)throw new \InvalidArgumentException('Too many facts');
  $clean=[];
  foreach($facts as $fact){
   if(!is_array($fact)||!isset($fact['source'],$fact['observed_at'],$fact['field'],$fact['value'])||!is_string($fact['source'])||!in_array($fact['source'],['USER_INPUT','LOCAL_HTML','GSC','GA4','DATAFORSEO','PAGESPEED'],true)||!is_string($fact['observed_at'])||!preg_match('/^\d{4}-\d{2}-\d{2}T/', $fact['observed_at'])||!is_string($fact['field'])||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$fact['field'])||!is_scalar($fact['value'])||is_bool($fact['value'])||strlen((string)$fact['value'])>2000)throw new \InvalidArgumentException('Invalid evidence');
   if(!self::validStamp($fact['observed_at'])||is_float($fact['value'])&&!is_finite($fact['value'])||is_string($fact['value'])&&(!preg_match('//u',$fact['value'])||str_contains($fact['value'],"\0")))throw new \InvalidArgumentException('Invalid evidence');
   $clean[]=['source'=>$fact['source'],'observed_at'=>$fact['observed_at'],'field'=>$fact['field'],'value'=>$fact['value']];
  }
  $contextKeys=['language','target_audience','objective'];$safeContext=[];
  foreach($contextKeys as $key){if(isset($context[$key])){if(!is_string($context[$key])||strlen($context[$key])>300||!preg_match('//u',$context[$key])||str_contains($context[$key],"\0"))throw new \InvalidArgumentException('Invalid context');$safeContext[$key]=$context[$key];}}
  $questions=[];
  if(!$clean)$questions[]='Add verified observations or clearly labeled user input before producing evidence-based recommendations.';
  if(!isset($safeContext['objective']))$questions[]='Specify the business objective.';
  $result=['service_id'=>$serviceId,'status'=>'NEEDS_CONNECTION','execution_mode'=>'OFFLINE_PREPARATION','provider_called'=>false,'billable'=>false,'charge_cents'=>0,'ai_generated'=>false,'facts'=>$clean,'context'=>$safeContext,'missing_inputs'=>$questions,'suggestions'=>[],'prompt_contract'=>['system'=>'Use only provided evidence; label assumptions; never invent rankings, traffic, revenue, citations or competitor facts. Return structured JSON with provenance for every finding.','required_output_fields'=>['finding','evidence_refs','confidence','recommendation','verification_method']],'note'=>'AI provider not connected. This is a validated input and prompt contract, not an AI analysis.'];
  return AIInputPrivacy::prepare($result);
 }
}
