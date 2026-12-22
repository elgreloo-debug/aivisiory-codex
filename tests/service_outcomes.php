<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/ServiceJourney.php';
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\ServiceWorkbench\ServiceJourney;
use AIVisiory\Seo\CanonicalFactorCatalog;

$services=json_decode(file_get_contents(__DIR__.'/../config/services.json'),true,512,JSON_THROW_ON_ERROR);
if(count(array_unique(array_column($services,'id')))!==35)throw new RuntimeException('service registry');
foreach($services as ['id'=>$service]){
    if(!ServiceJourney::group($service))throw new RuntimeException($service);
    foreach(['en','ru','uk'] as $lang){
        $r=['service'=>$service,'recommendations'=>[
            ['priority'=>'P2','recommended_fix'=>'later'],['priority'=>'P0','recommended_fix'=>'first']
        ]];
        $guide=ServiceJourney::guide($r+['status'=>'PARTIAL'],$lang);
        if(!$guide['tip']||$guide['action']!=='first')throw new RuntimeException($service);
        foreach(['NEEDS_DATA','NEEDS_CONNECTION'] as $state){
            $blocked=ServiceJourney::guide($r+['status'=>$state],$lang);
            if(!$blocked['needs_data']||$blocked['action']==='first'||$blocked['changes'])throw new RuntimeException($service);
        }
    }
}
$registry=CanonicalFactorCatalog::load(__DIR__.'/../config/factors.json');
$empty=CanonicalFactorCatalog::report($registry,[]);
foreach($registry as $id=>$definition){
    $item=$empty['factors'][$id];
    if($item['status']!=='NOT_MEASURED'||$item['recommendation']['claim']!=='UNVERIFIED')throw new RuntimeException($id);
    $sample=['factor_id'=>$id,'status'=>'OBSERVED','source'=>'HTML_ONLY','evidence'=>['count'=>0]];
    foreach([['evidence'=>[]],['evidence'=>null],['status'=>'NEEDS_REVIEW','evidence'=>[]],['source'=>'UNKNOWN'],['factor_id'=>'X00']] as $bad){
        try{CanonicalFactorCatalog::report($registry,['factors'=>[$id=>$bad+$sample]]);}
        catch(InvalidArgumentException){continue;}
        throw new RuntimeException("Invalid observation accepted for $id");
    }
}
echo "PASS 35 services in three locales and 349 missing-data checks, 1745 malformed observations rejected\n";
