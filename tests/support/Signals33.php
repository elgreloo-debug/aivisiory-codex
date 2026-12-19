<?php
declare(strict_types=1);
function signals33():array {
 $url='https://example.org/page';
 $cases=[];
 foreach(['signals_before','signals_after'] as $name){
  $fixed=$name==='signals_after';
  $content=$fixed?'<p>Чай с мятой и лимоном</p><cite><a href="/study">Study</a></cite><nav><a href="/a">Tea</a><a href="/b">Coffee</a></nav>':
   '<p>Чай, чай с мятой и лимонометр</p><cite>Study</cite><nav><a href="/a">More</a><a href="/b">More</a><a href="/c"></a></nav>';
  $preload='<link rel="preload" as="font" href="/a.woff2" crossorigin>';
  if(!$fixed)$preload.='<link rel="preload" as="font" href="a.woff2">';
  $date=$fixed?'2026-01-15':'2025-12-01';
  $html="<html><head><title>Store</title><meta property=\"article:modified_time\" content=\"$date\">$preload</head><body><h1>Store</h1>$content</body></html>";
  $cases[$name]=['html'=>$html,'url'=>$url,
   'http_evidence'=>['status'=>200,'observed_at'=>'2026-02-01T12:00:00Z','headers'=>['cache-control'=>$fixed?'private, max-age=600':'max-age=60, max-age=600']],
   'page_capture'=>['url'=>$url,'primary_keyword'=>'Чай','secondary_keywords'=>['мятой','лимоном'],'review_days'=>30,
    'robots'=>['url'=>'https://example.org/robots.txt','status'=>200,'body'=>"User-agent: *\nAllow: /".($fixed?'':"\nUser-agent: OAI-SearchBot\nDisallow: /page$\nUser-agent: GPTBot\nDisallow: /")]]];
 }
 return $cases;
}
