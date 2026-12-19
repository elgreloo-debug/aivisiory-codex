<?php
declare(strict_types=1);
function resources33():array {
 $url='https://example.org/page';
 $cases=[];
 foreach(['misleading','corrected'] as $name){
  $fixed=$name==='corrected';
  $links=$fixed?'<a href="/contact-us">Contact us</a><a href="/privacy-policy">Privacy</a><a href="/terms-of-use">Terms</a>':
    '<a href="/shop">Contact lenses</a><a href="/privacy-screen">Screen</a><a href="/search-terms">Search</a>';
  $media=$fixed?'<picture><source type="image/avif" srcset="large.avif 2x, small.webp 1x"><img src="photo.WEBP?v=1" loading=" lazy " alt="Photo"></picture><script src="/app.js"></script>':
    '<img src="photo.bmp" alt="Photo"><script src="//cdn.example.org/lib.js"></script>';
  $rows=[['type'=>'html','bytes'=>100,'status'=>200],['type'=>'css','bytes'=>30,'status'=>200],
   ['type'=>'js','bytes'=>20,'status'=>200],['type'=>'other','bytes'=>50,'status'=>200]];
  if(!$fixed)$rows=array_merge($rows,[$rows[2],['type'=>'js','bytes'=>0,'status'=>0],['type'=>'css','bytes'=>5,'status'=>404]]);
  $cases[$name]=['url'=>$url,'html'=>"<html><head><title>Example</title></head><body><h1>Test</h1>$links$media</body></html>",
   'page_capture'=>['url'=>$url,'network'=>$rows]];
 }
 return $cases;
}
