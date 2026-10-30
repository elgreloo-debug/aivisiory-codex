<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalDataProcessors.php';
require_once __DIR__.'/../src/Finance/FixedJobQuoteRegistry.php';
use AIVisiory\Services\LocalDataProcessors as P;
use AIVisiory\Finance\FixedJobQuoteRegistry as Q;
$r=P::run('growth_opportunities',['history'=>[['date'=>'2026-10-01','value'=>10],['date'=>'2026-10-02','value'=>20]],'keywords'=>[]]);
assert($r['result']['opportunity']==='REVIEW_OBSERVED_GROWTH');assert($r['result']['method_version']===P::VERSION);
$row=['query'=>'sample','clicks'=>1,'impressions'=>200,'position'=>7];
try{P::run('ctr_opportunities',['gsc_metrics'=>[$row,$row]]);throw new LogicException('DUPLICATE_COUNTED');}catch(InvalidArgumentException $e){assert($e->getMessage()==='DUPLICATE_GSC_METRIC');}
$temp=tempnam(sys_get_temp_dir(),'pricing514');
try{
 foreach(['{bad','null','[]','{"services":null}'] as $bad){file_put_contents($temp,$bad);try{Q::resolve('page_seo',$temp);throw new LogicException('INVALID_PRICING_ACCEPTED');}catch(DomainException $e){assert($e->getMessage()==='INVALID_PRICING_CONFIG');}}
 file_put_contents($temp,'{"services":{}}');try{Q::resolve('page_seo',$temp);throw new LogicException('UNPRICED_ACCEPTED');}catch(DomainException $e){assert($e->getMessage()==='FIXED_PRICE_NOT_VERIFIED');}
}finally{unlink($temp);}
echo "PASS growth direction, method version, duplicate evidence and invalid pricing fail-closed\n";
