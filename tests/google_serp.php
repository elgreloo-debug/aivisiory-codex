<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/SerpPanel.php';
use AIVisiory\Research\{GoogleSerp,SerpPanel};
function checkSerp(bool $ok):void { if (!$ok) throw new RuntimeException('SERP regression'); }
$input=GoogleSerp::task('example');
$result=['keyword'=>'example','location_code'=>2840,'language_code'=>'en','type'=>'organic',
    'datetime'=>'2026-12-20 19:00:00 +00:00','items_count'=>4,'items'=>[
        ['type'=>'organic','rank_group'=>2,'title'=>'<script>','url'=>'https://demo.example/'],
        ['type'=>'organic','rank_group'=>1,'title'=>'Other','url'=>'https://demo.example.org/'],
        ['type'=>'ai_overview','references'=>[['source'=>'<img>']]],
        ['type'=>'people_also_ask','items'=>[['title'=>'Example?']]],
    ]];
$task=['status_code'=>20000,'id'=>'00000000-0000-0000-0000-000000000001','cost'=>.002,
    'path'=>['v3','serp','google','organic','live','advanced'],'data'=>$input,'result'=>[$result]];
$receipt=['status_code'=>20000,'cost'=>.002,'tasks_error'=>0,'tasks'=>[$task]];
$parse=static fn($v)=>GoogleSerp::parse($v,'example','demo.example');
$row=$parse($receipt);
checkSerp($row['report']['position']===2 && $row['report']['organic'][0][0]===1);
foreach (['ru','uk','en'] as $lang) {
    ob_start();
    SerpPanel::panel([['at'=>$row['at']]+$row['report']],'demo.example',$lang);
    $html=ob_get_clean();
    checkSerp(str_contains($html,'&lt;script&gt;') && !str_contains($html,'<img>') && str_contains($html,'Example?'));
}
$copy=$receipt;
$copy['tasks'][0]['result'][0]['spell']=['keyword'=>'other'];
checkSerp($parse($copy)['report']['position']===null);
$copy=$receipt;
$item=&$copy['tasks'][0]['result'][0]['items'][0];
$item['url']='https://google.com/goto?url=opaque';
$item['breadcrumb']='https://demo.example › account';
$indirect=$parse($copy)['report'];
checkSerp($indirect['position']===null && $indirect['organic'][1][1]==='demo.example');
foreach ([['cost'=>.03],['_fixture'=>[]],['tasks_error'=>1],['tasks'=>[$task,$task]],
    ['tasks'=>[['data'=>['keyword'=>'changed']+$input]+$task]],
    ['tasks'=>[['result'=>[['language_code'=>'de']+$result]]+$task]],
    ['tasks'=>[['status_code'=>40100]+$task]]] as $bad) {
    try {$parse($bad+$receipt); throw new RuntimeException('Bad data accepted');}
    catch (UnexpectedValueException) {}
}
foreach (['','site:example.org','one OR two','"exact"'] as $bad) {
    try {GoogleSerp::task($bad); throw new RuntimeException('Bad phrase accepted');}
    catch (InvalidArgumentException) {}
}
echo "PASS SERP attribution, localization, indirect domains, query and cost guards\n";
$copy=$receipt;
$ref=&$copy['tasks'][0]['result'][0]['items'][2]['references'][0];
$ref['source']='demo.example';
foreach(['https://demo.example.org/','https://user@demo.example/','https://demo.example@other.example/','ftp://demo.example/','https://google.com/url?q=demo.example'] as $foreign){
    $ref['url']=$foreign;
    checkSerp(!$parse($copy)['report']['domain_cited']);
}
$ref['url']='https://DEMO.example/shop?ref=private';
$current=['at'=>$row['at']]+$parse($copy)['report'];
checkSerp($current['domain_cited']&&!str_contains(json_encode($current),'private'));
$older=['position'=>1,'at'=>'2026-12-18 03:00:00']+$current;
$render=static function(array $list):string{
    ob_start();
    SerpPanel::panel($list,'demo.example','en');
    return ob_get_clean();
};
$html=$render([$current,['keyword'=>'other']+$older,$older]);
checkSerp(str_contains($html,'Dropped 1')&&str_contains($html,'Project domain cited'));
foreach([['position'=>null],['suggestion'=>'spell'],['at'=>$current['at']]] as $missing){
    checkSerp(!str_contains($render([$current,$missing+$older]),'rank-change'));
}
checkSerp(!str_contains($render([$current,['at'=>'2026-12-19 03:00:00','position'=>null]+$older,$older]),'rank-change'));
echo "PASS observed ranking changes and exact-host AI Overview references\n";
