<?php
declare(strict_types=1);
use AIVisiory\Seo\ObservationReview as R;
require_once __DIR__.'/../src/Seo/ObservationReview.php';
function observeValue(string $id,array $args,mixed $expected):void {
 $row=R::review($id,array_combine(explode(' ',R::FIELDS[$id]),$args));
 if($row['value']!==$expected||$row['status']!==($expected===null?'NOT_MEASURED':'OBSERVED'))throw new RuntimeException($id);
}
observeValue('A33',['https://one.example/', ['url'=>'https://two.example/','indexed'=>true]],null);
observeValue('A33',['https://one.example/', ['url'=>'https://one.example/','indexed'=>false]],false);
observeValue('D15',[2,[1,1],['q','r','r']],false);
observeValue('D21',[40,10,'discount'],75.0);
observeValue('P09',[['informational'],2],0.0);
observeValue('K13',[[['01','1'],['2']]], [2,1]);
observeValue('N07',['x','x','2026-02-29'],false);
observeValue('N03',['+380 50 555 55 55','0505555555','east','west'],null);
observeValue('P12',[400,0],0);
observeValue('I15',[['a'=>1,'b'=>1]],null);
observeValue('G25',['I recommend not buying this'],false);
observeValue('C14',[['Cache-Status'=>'edge; hit; ttl=60']],true);
observeValue('C14',[['Cache-Status'=>'edge; fwd=miss']],false);
observeValue('H03',['Скачать инструкцию'],true);
observeValue('P15',[11,-1,100],false);
foreach([['P12',['revenue'=>1,'loss_percent'=>101]],['P12',['revenue'=>20]],['P12',['revenue'=>20,'loss_percent'=>2,'foo'=>1]],
 ['P09',['intents'=>['transaction'],'total_visits'=>0]],['D15',['total'=>1,'histogram'=>[-1,2],'review_ids'=>['r']]],['unknown',[]]] as [$id,$data]){
 try{R::review($id,$data);throw new RuntimeException("Accepted invalid $id");}catch(InvalidArgumentException){}
}
echo "PASS observation boundaries, missing data and invalid inputs\n";
