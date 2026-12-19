<?php
declare(strict_types=1);
function batchCases():array{
 $url='https://example.org/page';
 $cases=[];
 foreach([false,true] as $ok){
  $suffix=$ok?'after':'before';
  $graph=[
   ['@type'=>'LocalBusiness','name'=>'Shop','address'=>$ok?['@type'=>'PostalAddress','addressLocality'=>'Kyiv']:'???',
    'additionalType'=>$ok?'https://schema.org/Store':'???','openingHours'=>$ok?'Mo-Fr 09:00-18:00':'nonsense'],
   ['@type'=>'Product','name'=>'Tea','description'=>$ok?'Green tea':'','image'=>$ok?'/tea.jpg':'???',
    'offers'=>['@type'=>'Offer','price'=>12,'priceCurrency'=>$ok?'UAH':'ZZZ']]
  ];
  $html='<html><head><title>Tea</title><script type="application/ld+json">'.json_encode(['@context'=>'https://schema.org','@graph'=>$graph],JSON_THROW_ON_ERROR).'</script></head><body>Green tea</body></html>';
  $cases["schema/$suffix"]=['url'=>$url,'html'=>$html];
  $series=[];
  foreach([400,100,200,300,12] as $i=>$ms)$series[]=['url'=>$url,'at'=>"2026-01-01T00:00:0{$i}Z",'status'=>200]+($ok?['response_ms'=>$ms,'sample_kind'=>$i===4?'field':'lab']:[]);
  $cases["page_seo/$suffix"]=['url'=>$url,'html'=>'<html><body>Tea</body></html>','page_capture'=>['url'=>$url,'observations'=>$series]];
  foreach(['content_gaps','competitor_analysis'] as $s)$cases["$s/$suffix"]=['start'=>'2026-01-01','end'=>'2026-01-10','pages'=>[
   ['url'=>$url,'keywords'=>$ok?['tea','0','07','7']:['tea']],
   ['url'=>'https://a.example/page','keywords'=>['Tea','0','0','07']],
   ['url'=>'https://b.example/page','keywords'=>['0','7']],
  ]];
 }
 return $cases;
}
function batchIds():array{
 return ['schema'=>['N12','N04','N06','N05','H13','G30'],'page_seo'=>['C22'],'content_gaps'=>['B27','J07'],'competitor_analysis'=>['J08']];
}
