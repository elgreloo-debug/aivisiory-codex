<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/OfflineServiceGateway.php';
$g=new AIVisiory\Services\OfflineServiceGateway(__DIR__.'/../config/services.json');$n=0;
$rows=[['query'=>'keyword','clicks'=>1,'impressions'=>1000,'position'=>8],['query'=>'other','clicks'=>100,'impressions'=>1000,'position'=>2]];
foreach(['ctr_opportunities','ranking_opportunities'] as $id){$r=$g->executeLocal($id,['gsc_metrics'=>$rows]);if(count($r['result']['opportunities'])!==1||$r['result']['opportunities'][0]['query']!=='keyword')throw new RuntimeException($id);$n++;}
$r=$g->executeLocal('growth_opportunities',['history'=>[['date'=>'2026-01-01','value'=>100],['date'=>'2026-02-01','value'=>80]],'keywords'=>['abc','abc','def']]);if($r['result']['trend']['percent_change']!==-20.0||$r['result']['keyword_count']!==2)throw new RuntimeException('growth');$n++;
foreach([['clicks'=>101,'impressions'=>100,'position'=>1],['clicks'=>0,'impressions'=>0,'position'=>0],['clicks'=>'1','impressions'=>100,'position'=>2]] as $bad){try{$g->executeLocal('ctr_opportunities',['gsc_metrics'=>[['query'=>'bad']+$bad]]);throw new RuntimeException('accepted invalid');}catch(InvalidArgumentException $e){$n++;}}
echo "PASS $n local GSC assertions\n";
