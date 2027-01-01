<?php
declare(strict_types=1);
use AIVisiory\Seo\{FactorCatalogPage,FactorLocale};
require_once __DIR__.'/../../scripts/assert_disposable_mysql_v228.php';
require_once __DIR__.'/../../src/Seo/FactorCatalogPage.php';
function verifyScope(bool $ok):void{if(!$ok)throw new RuntimeException('Site filter failed');}
foreach(['ru','uk','en'] as $lang){
    $data=['factors'=>[]];
    foreach(FactorLocale::names($lang) as $id=>$name)
        $data['factors'][]=['factor_id'=>$id,'name'=>$name,'status'=>'NOT_MEASURED','category'=>$id[0],'source'=>null];
    $read=static fn(array $input,array $catalog)=>FactorCatalogPage::read($db,$catalog,$input,$lang,true);
    $scope=['factor_site'=>'non_store'];
    $all=$read([],$data);
    verifyScope($all['total']===349 && !isset($all['excluded_store']));
    $ids=[];
    for($i=1;$i<=14;$i++){
        $page=$read($scope+['factor_page'=>$i,'factor_sort'=>'id','factor_dir'=>'desc'],$data);
        verifyScope($page['total']===346 && $page['more']===($i<14) && $page['excluded_store']===['M11','M18','M22']);
        array_push($ids,...array_column($page['items'],'factor_id'));
    }
    $expected=array_diff(array_keys(FactorLocale::names($lang)),['M11','M18','M22']);
    rsort($expected,SORT_STRING);
    verifyScope($ids===$expected);
    foreach($data['factors'] as &$item){
        if($item['factor_id']==='M11')$item['status']='OBSERVED';
        if($item['factor_id']==='M18')$item['status']='NEEDS_REVIEW';
    }
    unset($item);
    $q=$read($scope+['factor_state'=>'measured'],$data);
    verifyScope($q['excluded_store']===['M22'] && array_column($q['items'],'factor_id')===['M18','M11']);
    verifyScope($read($scope+['factor_q'=>'m18','factor_state'=>'NEEDS_REVIEW'],$data)['total']===1);
    verifyScope($read($scope+['factor_q'=>'M22'],$data)['total']===0 && $read(['factor_q'=>'M22'],$data)['total']===1);
    foreach(['store',[],false] as $invalid) {
        try{$read(['factor_site'=>$invalid],$data);throw new LogicException('Invalid filter accepted');}
        catch(InvalidArgumentException $e){verifyScope($e->getMessage()==='INVALID_SITE_FILTER');}
    }
    echo "PASS $lang non-store MySQL, 14 pages, search, observed values and findings retained\n";
}
