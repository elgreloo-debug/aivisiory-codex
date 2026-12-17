<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../../src/Seo/DatasetFactorEvidence.php';
use AIVisiory\Seo\DatasetFactorEvidence;
$a='https://large.example/a?q=1';$b='https://large.example/a?q=2';
$base=['date'=>'2026-10-01','url'=>$b,'sessions'=>4,'channel'=>'organic','revenue_cents'=>100,'conversions'=>0.1];
$rows=[$base,['channel'=>'social','converted_sessions'=>2,'conversions'=>0.2]+$base,
 ['url'=>$a,'converted_sessions'=>3,'revenue_cents'=>-50]+$base];
foreach([$rows,array_reverse($rows)] as $order){
 $r=DatasetFactorEvidence::build('ga4',['start'=>'2026-10-01','end'=>'2026-10-02','rows'=>$order,
  'currency'=>'USD','url_dimension'=>'landingPagePlusQueryString'])['factors'];
 $pages=$r['O11']['evidence']['pages'];
 if(array_keys($pages)!==[$a,$b]||$pages[$a]['session_conversion_rate']!==0.75||
    $pages[$b]['converted_sessions']!==null||$pages[$b]['session_conversion_rate']!==null||
    $pages[$b]['conversions']!==0.3||$pages[$b]['sessions']!==8||$pages[$b]['revenue_cents']!==200||
    $r['H25']['status']!=='NOT_MEASURED'||$r['H27']['evidence']['revenue_minor_units_per_session']!==12.5)
    throw new LogicException('URL grouping, coverage or fractional sum');
}
echo "PASS both orders\n";
