<?php
declare(strict_types=1);
function shop33():array {
 $cases=[];
 foreach([false,true] as $ok){
  $review=['expected_types'=>['Service'],'store'=>true,'registration'=>'register','quote'=>'quote','lead'=>'lead',
   'feed_sku'=>'T1','feed_currency'=>'USD','feed_price'=>'0.00','stock_sku'=>'T1','stock_status'=>'InStock',
   'funnel'=>$ok?[40,20,10,5]:[40,10,20,5],'category'=>'Tea','facet_canonical'=>'https://example.org/page',
   'catalog'=>'https://example.org/catalog','checkout'=>'https://example.org/buy'];
  $offer=['@type'=>'Offer','price'=>0,'priceCurrency'=>$ok?'USD':'EUR','availability'=>$ok?'https://schema.org/InStock':'Unavailable',
   'shippingDetails'=>['shippingDestination'=>['addressCountry'=>'US'],'shippingRate'=>['currency'=>'USD','value'=>0]],
   'hasMerchantReturnPolicy'=>['merchantReturnLink'=>'https://example.org/return'],'warranty'=>['url'=>$ok?'https://example.org/warranty':'#']];
  $nodes=[
   ['@type'=>['Service','https://schema.org/Service'],'name'=>'Shipping','provider'=>$ok?'ABC':' '],
   ['@type'=>'Organization','name'=>'ABC','url'=>'https://example.org/','email'=>'help@example.org'],
   ['@type'=>'Product','sku'=>'T1','name'=>'Tea','description'=>'Green leaves','image'=>'https://example.org/tea.jpg',
    'additionalProperty'=>['name'=>'Sugar','value'=>$ok?0:false],'offers'=>$offer,
    'review'=>['author'=>'Sam','reviewBody'=>$ok?'Good tea':' '],'isAccessoryOrSparePartFor'=>['sku'=>$ok?'T2':'T1']],
   ['@type'=>'ProductGroup','name'=>'Tea','variesBy'=>'size','hasVariant'=>[['name'=>'Small','sku'=>'A'],['name'=>'Large','sku'=>$ok?'B':'A']]],
   ['@type'=>'ItemList','itemListElement'=>[['item'=>'https://example.org/page']]]
  ];
  if(!$ok)$nodes[2]['offers']['price']=-1;
  $html='<html><head><title>Tea shop</title>'.($ok?'<link rel="canonical" href="https://example.org/page">':'').
   '<script type="application/ld+json; charset=UTF-8">'.json_encode(['@context'=>'https://schema.org','@graph'=>$nodes],JSON_THROW_ON_ERROR).'</script></head><body>'.
   '<h1>'.($ok?'Tea':'Shop').'</h1><p>Shipping ABC Tea</p>';
  $html.=$ok?'<p>help@example.org Green leaves</p><img src="https://example.org/tea.jpg" alt="Leaves"><a href="https://example.org/page">Tea</a><a href="https://example.org/catalog">Catalog</a><a href="https://example.org/buy">Buy</a>':
   '<p hidden>help@example.org Green leaves</p><template><a href="https://example.org/buy">Buy</a></template>';
  foreach(['register','quote','lead'] as $id)$html.='<form id="'.$id.'"><input type="email" name="contact"><button'.($ok?'':' disabled').'>Send</button></form>';
  $cases[$ok?'shop_after':'shop_before']=['html'=>$html.'</body></html>','schema_review'=>$review];
 }
 $cases['shop_unknown']=['html'=>'<p>No store evidence</p>','schema_review'=>['store'=>true]];
 $cases['shop_broken']=['html'=>'<script type="application/ld+json">{bad}</script>','schema_review'=>['store'=>true]];
 return $cases;
}
