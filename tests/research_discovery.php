<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/Page.php';
use AIVisiory\Research\{Discovery as D,Reports};
function checkDiscovery(bool $ok):void {
    if(!$ok)throw new RuntimeException('Discovery regression at '.debug_backtrace()[0]['line']);
}
checkDiscovery(D::ratio(2,10)===.2 && D::ratio(1,0)===null && D::ratio(1,2,false)===null);
$series=[];
foreach([2024,2025] as $year)foreach(range(1,12) as $month)
    $series[]=compact('year','month')+['search_volume'=>$month>9?200:100];
checkDiscovery(count(D::seasons(array_reverse($series),2025))===12 && D::trend($series)===100.0);
$series[20]['search_volume']=null;
checkDiscovery(D::seasons($series,2025)===[] && D::trend($series)===null);
$sites=['store.example','rival.example'];
$names=array_fill_keys($sites,['City Gear']);
checkDiscovery(D::entity('City Gear',null,$names)===null && D::entity('CITY GEAR',$sites[0],$names)===$sites[0]);
$a=['system'=>'demo','market'=>'US','language'=>'en','date'=>'2026-01-01','model'=>'v1','mode'=>'search',
    'prompt'=>'one','version'=>1,'text'=>'OK','entities'=>[...$sites,...$sites],'commercial'=>true,
    'recommended'=>true,'links'=>['https://store.example.evil.example','https://rival.example']];
$b=array_replace($a,['prompt'=>'two','commercial'=>false,'links'=>null,'entities'=>[]]);
$r=D::radar([$a,$b,$a],$sites);
checkDiscovery($r['mentions']===[1,2]&&$r['citations']===[0,1]&&$r['voice']===[1,2]&&$r['gaps']===['one@1']&&$r['recommendations']===[1,1]);
$a['date']=$b['date']='2026-01-02';
$a['links']=['https://store.example/1','https://store.example/2'];
$next=D::radar([$b,$a],$sites);
checkDiscovery($next['citations']===[1,1] && D::delta($r,$next)===0 && D::delta($r,D::radar([$a],$sites))===null);
$a['model']=$b['model']='v2';
checkDiscovery(D::delta($r,D::radar([$a,$b],$sites))===null);
try{D::radar([$a,array_replace($b,['market'=>'GB'])],$sites);checkDiscovery(false);}catch(InvalidArgumentException){}
foreach([0,1] as $market)foreach([0,1] as $device){
    $s=new Reports('store.example',$market,$device,0,0,10,'ru');
    checkDiscovery(count(array_unique(array_merge(...array_column(D::topics($s),0))))===9);
}
echo "PASS discovery scope, trends, seasonality, aliases, sample sizes and comparison guards\n";
