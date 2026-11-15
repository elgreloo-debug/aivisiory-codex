<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalContentGapEvaluator.php';
use AIVisiory\Services\LocalContentGapEvaluator as G;
$n=0;function cgu(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);$n++;}
$cases=[['Oil Filter','Brake Pads'],['Киев туризм','Львов отели'],['Київ туризм','Львів готелі'],['München Reise','Köln Hotels']];
foreach($cases as [$target,$gap]){$input=[['url'=>'https://one.example/a','keywords'=>[mb_strtoupper($target,'UTF-8'),$gap,mb_strtoupper($gap,'UTF-8')]],['url'=>'https://two.example/a','keywords'=>[mb_strtolower($gap,'UTF-8')]]];$r=G::evaluate('https://target.example/a',[$target],$input)['result'];cgu($r['gap_count']===1,'case variants must not create false gaps: '.$target);cgu($r['target_keyword_count']===1,'target count');cgu($r['gaps'][0]['competitor_count']===2,'unique competitor support');cgu(mb_strtolower($r['gaps'][0]['keyword'],'UTF-8')===mb_strtolower($gap,'UTF-8'),'only genuine supplied-list gap');cgu(array_keys($r['lexical_clusters'])===[mb_strtolower($gap,'UTF-8')],'Unicode lexical prefix');cgu($r['gaps'][0]['evidence']['independent_serp_verification']===false,'no ranking verification claim');}
echo json_encode(['status'=>'PASS','checks'=>$n,'scope'=>'Independent EN/RU/UA/accented Latin case examples,unique support,no false target absence;not semantic/SEO acceptance']).PHP_EOL;
