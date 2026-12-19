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
