<?php
declare(strict_types=1);
require __DIR__.'/schema_values.php';
$count=0;
$expect=function($node,$id,$valid)use($check,&$count){
    $row=$check([$node])[$id];
    if($row['status']!==($valid?'OBSERVED':'NEEDS_REVIEW')||$row['evidence']['review_errors']!==($valid?0:1))
        throw new RuntimeException($id.' '.json_encode($node));
    $count++;
};
foreach(['USD','EUR','UAH','GBP','CAD','AUD','CHF','CNY','eur','JPY','',null] as $i=>$v)
    $expect(['priceCurrency'=>$v]+$offer,'N12',$i<8);
foreach(['/tea.png','https://example.org/a',['contentUrl'=>'/a'],['@id'=>'/b'],['/a','/b'],'//x','/','/?a','/a b',['/a',''],null] as $i=>$v)
    $expect(['image'=>$v]+$product,'H13',$i<5);
foreach(['name','description'] as $key)$expect([$key=>" \t"]+$product,'H13',false);
foreach(['Mo','Mo-Fr, Su 00:00-23:59','PH 22:00-01:00','Mo 24:00-01:00','We 23:60-04:00','XX',''] as $i=>$v)
    $expect(['openingHours'=>$v]+$shop,'N05',$i<3);
foreach(['opens'=>'09:00:60','closes'=>'24:00','dayOfWeek'=>'Funday'] as $k=>$v)
    $expect(['openingHoursSpecification'=>[$k=>$v]+$shop['openingHoursSpecification']]+$shop,'N05',false);
foreach(['https://schema.org/Store',['https://schema.org/Store','https://schema.org/Market'],'http://schema.org/Store','https://schema.org/store','https://schema.org/Store?x',[]] as $i=>$v)
    $expect(['additionalType'=>$v]+$shop,'N06',$i<2);
foreach(['PostalAddress',['Place','https://schema.org/PostalAddress'],'Thing'] as $i=>$v)
    $expect(['address'=>['@type'=>$v,'addressLocality'=>'X']]+$shop,'N04',$i<2);
if($check([['address'=>['@type'=>null,'addressLocality'=>'X']]+$shop])['N04']['status']!=='NOT_MEASURED')throw new RuntimeException('Invalid type');
foreach(['',null,'   '] as $v)$expect(['address'=>['@type'=>'PostalAddress','addressLocality'=>$v]]+$shop,'N04',false);
foreach([[$product],[$product,['image'=>'']+$product],[['name'=>'']+$product]] as $i=>$nodes){
    $g=$check($nodes)['G30'];
    if(($g['status']==='OBSERVED')!==($i===0))throw new RuntimeException('graph '.$i);
}
echo "PASS $count schema boundaries and three graph controls\n";
