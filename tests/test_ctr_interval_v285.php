<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalDataProcessors.php';
use AIVisiory\Services\LocalDataProcessors;
foreach ([['clicks'=>1,'impressions'=>200],['clicks'=>0,'impressions'=>100],['clicks'=>100,'impressions'=>100]] as $row) {
 $r=LocalDataProcessors::run('ctr_opportunities',['gsc_metrics'=>[['query'=>'test','clicks'=>$row['clicks'],'impressions'=>$row['impressions'],'position'=>3]]]);
 $item=$r['result']['opportunities'][0]??null;
 if ($row['clicks']===100) {if($item!==null)throw new RuntimeException('Unexpected opportunity');continue;}
 if(!is_array($item)||!isset($item['ctr_interval']))throw new RuntimeException('Missing interval');
 $interval=$item['ctr_interval'];$ctr=$item['ctr_percent'];
 if($interval['lower_percent']>$ctr||$interval['upper_percent']<$ctr)throw new RuntimeException('Invalid interval');
}
echo "CTR interval tests PASS\n";
