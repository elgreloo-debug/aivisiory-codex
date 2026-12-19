<?php
declare(strict_types=1);
function formsGeo33():array{
 $cases=[];
 foreach(['before','after'] as $stage){
  $fixed=$stage==='after';
  $title=$fixed?'Tea | Shop':'Teapot';
  $name=$fixed?',"name":"Tea"':'';
  $heading=$fixed?'Order':'Shop';
  $aria=$fixed?'aria-label="Search"':'';
  $email=$fixed?'aria-label="Email" name="email"':'';
  $hidden=$fixed?'':'hidden';
  $cases['formsgeo_'.$stage]=['url'=>'https://example.org/page','brand_reference'=>'Tea','html'=>
   <<<HTML
   <html><head><title>$title</title><script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization"$name}</script></head>
   <body><h1>Shop</h1><h2>$heading</h2><form role="search"><input type="search" $aria><select name="category" aria-label="Category"><option>All</option></select></form>
   <form><input type="email" required $email><button $hidden>Send request</button></form></body></html>
   HTML];
 }
 return $cases;
}
