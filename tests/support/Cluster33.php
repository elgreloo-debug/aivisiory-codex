<?php
declare(strict_types=1);
function cluster33():array {
 $url='https://example.org/page';
 $alt='https://example.org/uk';
 $head=static fn($a,$b,$canonical)=>'<html><head><link rel="alternate" hreflang="EN" href="'.$a.'"><link rel="alternate" hreflang="uk" href="'.$b.'"><link rel="canonical" href="'.$canonical.'"></head><body>Tea</body></html>';
 $pair=static fn($html,$other)=>['html'=>$html,'page_review'=>['locale_cluster'=>['language'=>'en','translations'=>[['language'=>'uk','url'=>$alt]+($other===null?[]:['html'=>$other])]]]];
 $result=[
  'locale_before'=>$pair($head($url,$url,$alt),$head($alt,$alt,$url)),
  'locale_after'=>$pair($head($url,$alt,'/page'),$head($url,$alt,'/uk')),
  'locale_unknown'=>$pair($head($url,$alt,$url),null)
 ];
 $nodes=[
  ['@type'=>'Organization','name'=>'Shop','url'=>'https://example.org/'],
  ['@type'=>'LocalBusiness','name'=>'Shop','address'=>'Paris'],
  ['@type'=>'Product','name'=>'Tea','image'=>'https://example.org/tea.jpg'],
  ['@type'=>'Offer','price'=>0,'priceCurrency'=>'EUR'],
  ['@type'=>'AggregateRating','ratingValue'=>4,'reviewCount'=>2],
  ['@type'=>'BreadcrumbList','itemListElement'=>[['position'=>1,'name'=>'Tea']]],
  ['@type'=>'Article','headline'=>'Tea','author'=>'Ann','datePublished'=>'2026-12-01'],
  ['@type'=>'BlogPosting','headline'=>'Tea','author'=>'Ann','datePublished'=>'2026-12-01'],
  ['@type'=>'VideoObject','name'=>'Tea','description'=>'Making tea','thumbnailUrl'=>'https://example.org/v.jpg','uploadDate'=>'2026-12-01'],
  ['@type'=>'Recipe','name'=>'Tea','recipeIngredient'=>['Tea'],'recipeInstructions'=>['Brew']],
  ['@type'=>'Event','name'=>'Tasting','startDate'=>'2026-12-01','location'=>'Paris'],
  ['@type'=>'JobPosting','title'=>'Taster','description'=>'Taste tea','datePosted'=>'2026-12-01','hiringOrganization'=>'Shop'],
  ['@type'=>'SoftwareApplication','name'=>'App','applicationCategory'=>'Tools','operatingSystem'=>'Linux'],
  ['@type'=>'FAQPage','mainEntity'=>[['@type'=>'Question','name'=>'Tea?','acceptedAnswer'=>['text'=>'Yes']]]]
 ];
 $json=static fn($items)=>'<script type="application/ld+json">'.json_encode(['@context'=>'https://schema.org','@graph'=>$items],JSON_THROW_ON_ERROR).'</script>';
 $bad=$nodes;
 foreach($bad as $i=>$row)$bad[$i][array_keys($row)[1]]=" \u{00a0} ";
 $bad[3]['price']=-1;
 $bad[4]=$nodes[4];$bad[4]['reviewCount']=1.5;
 $result['profile_before']=['html'=>$json($bad)];
 $result['profile_after']=['html'=>$json($nodes)];
 $result['profile_broken']=['html'=>'<script type="application/ld+json">{bad}</script>'];
 $result['profile_absent']=['html'=>'<html><body>No structured data</body></html>'];
 return $result;
}
