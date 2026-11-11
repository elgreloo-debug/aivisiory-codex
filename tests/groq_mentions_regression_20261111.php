<?php
declare(strict_types=1);
require_once __DIR__.'/../scripts/groq_quality_bridge_20261110.php';
$n=0;function mr(bool $ok,string $why):void{global $n;$n++;if(!$ok)throw new RuntimeException($why);}
function mrEnvelope(array $findings):array{return ['object'=>'chat.completion','model'=>GroqQualityProbe::MODEL,'choices'=>[['index'=>0,'finish_reason'=>'stop','message'=>['role'=>'assistant','content'=>json_encode(['findings'=>$findings],JSON_THROW_ON_ERROR)]]],'usage'=>['prompt_tokens'=>100,'completion_tokens'=>50,'total_tokens'=>150]];}
foreach(['en','ru','uk'] as $lang){
 $f=['finding'=>'SUPPLIED_CITATIONS_REVIEW','evidence_refs'=>['fact_0','fact_1'],'confidence'=>'LOW','recommendation'=>['en'=>'Review supplied citations','ru'=>'Проверьте предоставленные цитаты','uk'=>'Перевірте надані цитати'][$lang],'verification_method'=>'Compare both supplied fields'];
 mr(GroqQualityProbe::evaluate('ai_mentions',$lang,'positive',mrEnvelope([$f]))['status']==='PASS','both required observations accepted');
 foreach(['negative','no_evidence'] as $scenario)mr(GroqQualityProbe::evaluate('ai_mentions',$lang,$scenario,mrEnvelope([]))['findings']===[],'no invented finding');
 foreach(['positive','no_evidence'] as $scenario){$bad=$f;$bad['evidence_refs']=$scenario==='positive'?['fact_1']:[];try{GroqQualityProbe::evaluate('ai_mentions',$lang,$scenario,mrEnvelope([$bad]));throw new LogicException('historical invalid response accepted');}catch(InvalidArgumentException $e){mr(GroqQualityProbe::reason($e)===($scenario==='positive'?'QUALITY_EVIDENCE_COVERAGE':'MISSING_EVIDENCE_REFERENCES'),'historical six failures still rejected');}}
 $body=GroqQualityProbe::prepare('ai_mentions',$lang,'no_evidence')['body'];$payload=json_decode($body['messages'][1]['content'],true,32,JSON_THROW_ON_ERROR);mr($payload['evidence']===[],'empty evidence not replaced with invented observations');mr(str_contains($body['messages'][0]['content'],'Cite BOTH refs')&&str_contains($body['messages'][0]['content'],'Missing evidence is not evidence'),'prompt disambiguates missing evidence and missing citations');
}
echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Three locales,unchanged independent oracle;historical six failures remain rejected;synthetic envelopes,no network'])."\n";
