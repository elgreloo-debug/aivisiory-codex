<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/Seo/DatasetFactorEvidence.php';
use AIVisiory\Seo\DatasetFactorEvidence as D;
$d=['start'=>'2026-10-01','end'=>'2026-10-02','currency'=>'USD'];
$one=['date'=>$d['start'],'url'=>'https://large.example/a','channel'=>'organic','sessions'=>10,'converted_sessions'=>2,'conversions'=>3.5,'revenue_cents'=>2000];
$two=array_replace($one,['date'=>$d['end'],'sessions'=>30,'converted_sessions'=>4,'conversions'=>5.5,'revenue_cents'=>-400]);
foreach([true,false] as $complete){
 if(!$complete)unset($two['converted_sessions']);
 foreach(['landingPage','landingPagePlusQueryString','pagePath','pagePathPlusQueryString',null] as $dim){
  $r=D::build('ga4',$d+['rows'=>[$one,$two],'url_dimension'=>$dim])['factors'];
  if(($r['H25']['evidence']['session_conversion_rate']??null)!==($complete?0.15:null))throw new LogicException('rate');
  if($r['H27']['evidence']['revenue_minor_units_per_session']!=40||$r['H31']['evidence']['revenue_cents']!==1600||$r['O13']['evidence']['revenue_cents']!==1600)throw new LogicException('revenue');
  if(($r['O11']['status']==='OBSERVED')!==in_array($dim,['landingPage','landingPagePlusQueryString'],true))throw new LogicException('scope');
 }
}
$build=static fn(array $rows,string $dim='landingPage')=>D::build('ga4',$d+['rows'=>$rows,'url_dimension'=>$dim])['factors'];
foreach($build([]) as $factor)if($factor['status']!=='NOT_MEASURED')throw new LogicException('empty');
foreach([-1000000000000,0,1000000000000] as $amount){
 $r=$build([array_replace($one,['revenue_cents'=>$amount,'converted_sessions'=>0,'conversions'=>11.125])]);
 if($r['H25']['evidence']['session_conversion_rate']!=0||$r['H25']['status']!=='OBSERVED')throw new LogicException('events');
 if($r['H27']['evidence']['revenue_minor_units_per_session']!=$amount/10)throw new LogicException('per');
 foreach(['H31','O13'] as $id)if($r[$id]['evidence']['revenue_cents']!==$amount)throw new LogicException('signed');
}
$bad=[ [[$one,$one]], [[$one],'unknown'] ];
foreach([['date'=>'2026-10-03'],['sessions'=>-1],['currency'=>'EUR'],['converted_sessions'=>11],
 ['revenue_cents'=>1000000000001],['revenue_cents'=>-1000000000001],['conversions'=>0.1234567],
 ['conversions'=>-1],['revenue_cents'=>1.5]] as $changes)$bad[]=[[array_replace($one,$changes)]];
foreach($bad as $i=>$args){
 try{$build(...$args);}catch(InvalidArgumentException){continue;}
 throw new LogicException("Invalid input accepted: $i");
}
echo json_encode(['status'=>'PASS','scope_profiles'=>10,'empty'=>1,'signed_profiles'=>3,'invalid_inputs'=>count($bad)],JSON_THROW_ON_ERROR).PHP_EOL;
