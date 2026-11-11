<?php
declare(strict_types=1);
require_once __DIR__.'/../../scripts/groq_recommendation_detail_20261111.php';
$r4=json_decode(file_get_contents(__DIR__.'/live-ctr-r4/report.json'),true,64,JSON_THROW_ON_ERROR);$n=0;
foreach($r4['checks'] as $c)if($c['scenario']==='positive'&&in_array($c['language'],['ru','uk'],true)){
 try{GroqRecommendationDetail::validate($c['service'],$c['language'],$c['findings'][0]);throw new LogicException('English verification accepted for RU/UK');}
 catch(InvalidArgumentException $e){if($e->getMessage()!=='QUALITY_VERIFICATION_LOCALE_REQUIRED')throw $e;$n++;}
}
if($n!==2)throw new RuntimeException('Two actual historical cases required');
echo json_encode(['status'=>'PASS','cases'=>$n,'scope'=>'Actual recorded English verification strings rejected for RU/UK;offline only'])."\n";
