<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/KeywordReview.php';
use AIVisiory\ServiceWorkbench\KeywordReview;
$input=['start'=>'2026-01-01','end'=>'2026-01-02'];
$cases=[
    ['en','HOW TO install','informational'],['en','Compare prices near me','commercial',true],
    ['en','Login software comparison','commercial'],['en','Order history','unknown'],
    ['en','Do not buy tea','unknown'],['en',"Don't buy X2",'unknown'],['en','Near future','unknown'],
    ['en','preorder123','unknown'],['en','Coffee','unknown'],['en','Sign in','navigational'],
    ['ru','КУПИТЬ чай рядом','transactional',true],['ru','Личный кабинет','navigational'],
    ['ru','Как заказать чай','unknown'],['ru','Не покупать','unknown'],['ru','Сравнение моделей','commercial'],
    ['ua','Придбати чай поруч','transactional',true],['ua','КУПИТИ чай','transactional'],
    ['ua','Порівняння цін','commercial'],['uk','Як встановити','informational'],
    ['ua','Не замовити','unknown'],['ua','Офіційний сайт','navigational'],
];
foreach($cases as $case){
    [$locale,$query,$expected]=$case;
    $data=$input+['rows'=>[['keyword'=>$query,'intent'=>'commercial']]];
    $result=KeywordReview::review($data,$locale);
    $r=$result['rows'][0];
    if($r['suggestion']!==$expected||$r['local_cue']!==($case[3]??false)||$r['imported']!=='commercial'
        ||$r['conflict']!==!in_array($expected,['unknown','commercial'],true)||$result['provider_verified'])
        throw new RuntimeException("Intent review: $query");
}
try{KeywordReview::review($input,'xx');throw new RuntimeException('Unsupported locale');}
catch(InvalidArgumentException $e){}
echo "PASS 21 lexical reviews, locale rejection and preservation of imported intent\n";

$year=['year'=>2024,'market'=>'UA','language'=>'uk','source'=>'mock','metric'=>'search-volume',
    'seasons'=>['winter'=>8,'spring'=>1,'summer'=>2,'autumn'=>0]];
$next=['year'=>2025]+$year;
$checkDemand=static function(array $years)use($input):array {
    $r=KeywordReview::review($input+['rows'=>[['keyword'=>'Яблука','demand'=>$years],['keyword'=>'Акція']]],'ua');
    if(isset($r['rows'][0]['demand'])||$r['rows'][1]['keyword']!=='Яблука')throw new RuntimeException('Wrong term');
    return $r['rows'][1]['demand'];
};
$d=$checkDemand([$next,$year]);
if($d['repeated_peak']!=='winter'||$d['annual_change']!==0)throw new RuntimeException('Missing peak or zero');
$tied=$next;
$tied['seasons']['spring']=8;
if($checkDemand([$year,$tied])['repeated_peak']!==null)throw new RuntimeException('Tied peak');
if($checkDemand([$next,['year'=>2023]+$year])['annual_change']!==null)throw new RuntimeException('Nonconsecutive years');
foreach([['market'=>'FR'],['language'=>'en'],['source'=>'new'],['metric'=>'visits'],['year'=>2024],
    ['year'=>2026],['seasons'=>['winter'=>4]],['annual_total'=>25]] as $bad){
    try{$checkDemand([$year,$bad+$next]);throw new RuntimeException('Accepted mismatched years');}
    catch(InvalidArgumentException $e){}
}
echo "PASS annual comparison, stable keyword identity, ties, gaps and 8 invalid series\n";

$observation=['observed_at'=>'2026-01-02T23:59:59Z','location'=>'Kyiv','description'=>'Чай'];
$rank=['url'=>'https://shop.test/tea','position'=>2];
$check=static function(array $row,array $change=[])use($observation,$rank){
    $sample=$change+$observation+['result'=>$row+$rank];
    $r=KeywordReview::review(['start'=>'2026-01-01','end'=>'2026-01-02',
        'rows'=>[['keyword'=>'Чай','intent'=>'commercial','observation'=>$sample]]],'ua');
    return $r['rows'][0]['observation'];
};
$r=$check([]);
if($r['description_match']!==null||$r['product_result_reported']!==null||$r['snippet_observed'])
    throw new RuntimeException('Missing evidence');
$r=$check(['snippet'=>'Чай для дому','features'=>['markup']]);
if($r['description_match']!==false||$r['product_result_reported']!==false||!$r['snippet_observed'])
    throw new RuntimeException('Markup or partial text credited');
foreach([[[],['observed_at'=>'2026-01-03T00:00:00Z']],[['position'=>0],[]],[['features'=>'product-result'],[]],
    [['schema'=>'Product'],[]],[[],['location'=>'']]] as [$row,$change]){
    try{$check($row,$change);throw new RuntimeException('Invalid observation accepted');}
    catch(InvalidArgumentException){}
}
echo "PASS observed snippet, missing evidence, markup and observation bounds\n";

$terms=['text'=>'DO_NOT_ECHO ЦІНА, ціна 07 X22 A А','targets'=>['ціна','07','7','X2','A','А']];
$sample=['start'=>'2026-01-01','end'=>'2026-01-02','rows'=>[['keyword'=>'купити','intent'=>'unknown','coverage'=>$terms]]];
$review=KeywordReview::review($sample,'ua');
$coverage=$review['rows'][0]['coverage'];
if($coverage['matched']!==4||$coverage['missing_indexes']!==[2,3]||$coverage['coverage_percent']!==66.6667
    ||str_contains(json_encode($review),'DO_NOT_ECHO'))throw new RuntimeException('Identity or source leaked');
foreach([[],['а','А'],[''],['two words'],[123],array_fill(0,201,'x')] as $bad){
    try{KeywordReview::coverage(['targets'=>$bad]+$terms);throw new RuntimeException('Invalid targets');}
    catch(InvalidArgumentException){}
}
echo "PASS unique declared terms, homographs, boundaries and withheld raw text\n";

$site='https://shop.test/';
$pages=[
    ['url'=>$site.'hub','topic'=>'ЧАЙ','hub'=>true,'links'=>[$site.'a',$site.'b']],
    ['url'=>$site.'a','topic'=>'чай','hub'=>false,'links'=>[$site.'hub',$site.'hub']],
    ['url'=>$site.'b','topic'=>'чай','hub'=>false,'links'=>[$site.'a']],
];
$map=static fn($pages)=>KeywordReview::review(['start'=>'2026-01-01','end'=>'2026-01-01',
    'rows'=>[],'topic_map'=>$pages],'uk')['topic_map'];
$group=$map($pages)['groups'][0];
if($group['missing_return']!==1||$group['missing_outbound']!==0||$group['reciprocal']!==false)
    throw new RuntimeException('Duplicate return replacing another page');
$pages[2]['links'][]=$site.'hub';
if(!$map($pages)['groups'][0]['reciprocal'])throw new RuntimeException('Missing reciprocal group');
$pages[2]['hub']=true;
if($map($pages)['groups'][0]['reason']!=='MULTIPLE_HUBS'||$map($pages)['missing_hubs']!==[])
    throw new RuntimeException('Ambiguous hub');
$pages[0]['hub']=$pages[2]['hub']=false;
if($map($pages)['missing_hubs']!==['чай'])throw new RuntimeException('Missing topic hub');
foreach([['links'=>null],['links'=>['https://other.test/p']],['url'=>$site.'hub'],['hub'=>1],['topic'=>'']] as $bad){
    $copy=$pages;
    $copy[2]=$bad+$copy[2];
    try{$map($copy);throw new RuntimeException('Invalid topic page');}
    catch(InvalidArgumentException){}
}
echo "PASS topic clusters, duplicate edges, return links, missing and ambiguous hubs\n";
