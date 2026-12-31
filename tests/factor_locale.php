<?php
declare(strict_types=1);
use AIVisiory\Seo\{PageReportPipeline,StoredFactorCoverage,FactorLocale};
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/Seo/StoredFactorCoverage.php';
require_once __DIR__.'/../src/Seo/FactorLocale.php';

$ids=array_column(json_decode(file_get_contents(__DIR__.'/../config/factors.json'),true,16,JSON_THROW_ON_ERROR),'ID');
$url='https://example.org/';
$report=PageReportPipeline::analyze('<html><head><title>Test</title></head><body><p>Test</p></body></html>',$url,200);
$raw=StoredFactorCoverage::read($report);
foreach(['ru','uk','en'] as $lang){
    $names=FactorLocale::names($lang);
    $coverage=FactorLocale::coverage($raw,$lang);
    if(count($names)!==349||array_diff($ids,array_keys($names))||count($coverage['factors'])!==349)throw new RuntimeException($lang);
    foreach($coverage['factors'] as $index=>$row){
        $id=$row['factor_id'];
        if($row['name']!==$names[$id]||!trim($row['name'])||($lang==='en'&&preg_match('/\p{Cyrillic}/u',$row['name'])))throw new RuntimeException("$lang $id");
        foreach(['recommendation','limitation'] as $key)if(!is_string($row[$key])||!trim($row[$key]))throw new RuntimeException("$lang $id $key");
        foreach(['evidence','status','source'] as $key)if($row[$key]!==$raw['factors'][$index][$key])throw new RuntimeException($key);
    }
}
echo "PASS 349 factor names and stored results in RU, UK and EN\n";
