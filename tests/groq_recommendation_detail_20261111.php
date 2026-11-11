<?php
declare(strict_types=1);
require_once __DIR__.'/../scripts/groq_recommendation_detail_20261111.php';require_once __DIR__.'/../scripts/groq_quality_bridge_20261110.php';
$n=0;function dq(bool $v,string $why):void{global $n;$n++;if(!$v)throw new RuntimeException($why);}function dqReject(string $s,string $l,array $f):void{try{GroqRecommendationDetail::validate($s,$l,$f);throw new LogicException('weak recommendation accepted');}catch(InvalidArgumentException $e){dq(true,'specific quality rejection');}}
foreach(['en','ru','uk'] as $lang){$prefix=['en'=>'Review','ru'=>'Проверьте','uk'=>'Перевірте'][$lang];$target=['en'=>'your content','ru'=>'свой контент','uk'=>'свій контент'][$lang];$cases=['content_gaps'=>['recommendation'=>$prefix.' '.$target,'verification_method'=>'Compare own_topics with supplied_competitor_topics'],'search_intent'=>['recommendation'=>$prefix.' query','verification_method'=>'Check query for literal buy'],'ctr_opportunities'=>['recommendation'=>['en'=>'Review the source before choosing changes','ru'=>'Проверьте источник данных перед изменениями','uk'=>'Перевірте джерело даних перед змінами'][$lang],'verification_method'=>'Recompute clicks / impressions and check position in range 1–10']];
 foreach($cases as $service=>$finding){GroqRecommendationDetail::validate($service,$lang,$finding);dq(true,'bounded concrete recommendation accepted');$bad=$finding;$bad['verification_method']='Manual semantic review';dqReject($service,$lang,$bad);}
 $bad=$cases['content_gaps'];$bad['recommendation']=$prefix.' competitor topic list';dqReject('content_gaps',$lang,$bad);
 foreach(['Review the campaign','Проверьте рекламную кампанию','Перевірте рекламну кампанію'] as $text){$bad=$cases['ctr_opportunities'];$bad['recommendation']=$text;dqReject('ctr_opportunities',$lang,$bad);}
 foreach(['Recompute `clicks` / **impressions** and position 1‑10','Check clicks / impressions; position between 1 and 10'] as $formatted){$valid=$cases['ctr_opportunities'];$valid['verification_method']=$formatted;GroqRecommendationDetail::validate('ctr_opportunities',$lang,$valid);dq(true,'equivalent formula/range formatting accepted');}
 foreach(['Review the source and optimize creatives','Перевірте джерело та змініть таргетинг'] as $unsafe){$bad=$cases['ctr_opportunities'];$bad['recommendation']=$unsafe;dqReject('ctr_opportunities',$lang,$bad);}
 $bad=$cases['ctr_opportunities'];$bad['recommendation']=$prefix.' CTR';dqReject('ctr_opportunities',$lang,$bad);
 $bad=$cases['ctr_opportunities'];$bad['verification_method']='clicks / impressions';dqReject('ctr_opportunities',$lang,$bad);
}
$old=json_decode(file_get_contents(__DIR__.'/../verification/groq-live-clients-2026-11-11/live/report.json'),true,64,JSON_THROW_ON_ERROR);
foreach($old['checks'] as $c)if(in_array($c['service'],GroqRecommendationDetail::SERVICES,true))dqReject($c['service'],'en',$c['findings'][0]);
echo json_encode(['status'=>'PASS','assertions'=>$n,'scope'=>'Three quality defects,EN/RU/UK,independent good/bad examples and rejection of three actual historical weak findings;not complete semantic certification'])."\n";
