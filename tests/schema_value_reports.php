<?php
declare(strict_types=1);
use AIVisiory\Seo\PageElements;
use AIVisiory\ServiceWorkbench\{Executor,Pdf,View};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/support/PdfOrder.php';

// Repeat the same URL with corrected source. The evidence must reflect the current HTML.
$ids=['G30','H13','N04','N05','N06','N12'];
$url='https://example.org/shop';
foreach(['en','ru','ua'] as $lang){
 $texts=PageElements::texts($lang);
 foreach([true,false] as $before){
  $nodes=[
   ['@type'=>'Product','name'=>'Tea','description'=>'Black tea','image'=>$before?'':'/tea.jpg'],
   ['@type'=>'LocalBusiness','name'=>'Shop',
    'address'=>['@type'=>'PostalAddress','addressLocality'=>$before?' ':'Kyiv'],
    'openingHours'=>$before?'Mo 30:00-17:00':'Mo 09:00-17:00',
    'additionalType'=>$before?'???':'https://schema.org/Store'],
   ['@type'=>'Offer','price'=>12,'priceCurrency'=>$before?'ZZZ':'UAH']
  ];
  $html='<html><head><script type="application/ld+json">'.json_encode(['@graph'=>$nodes],JSON_THROW_ON_ERROR).'</script></head><body>Shop</body></html>';
  $result=Executor::run('schema',compact('html','url'),7,$lang,['url'=>$url]);
  $saved=['id'=>$before?42:43,'created_at'=>'2026-12-19','result'=>$result];
  $checks=array_column($result['checks'],null,'code');
  $view=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
  $expected=['#'.$saved['id']];
  foreach($ids as $id){
   $row=$checks[$id];
   pdfCheck($row['status']===($before?'NEEDS_REVIEW':'OBSERVED'),"$lang $id state");
   pdfCheck($row['evidence']['html_sha256']===hash('sha256',$html),"$lang $id source");
   pdfCheck(str_contains($view,$texts[$id]),"$lang $id advice");
   $expected[]=$id;
   $expected[]=$texts[$id];
  }
  $file=tempnam(sys_get_temp_dir(),'schema-values-');
  try{
   file_put_contents($file,Pdf::render($saved,$lang));
   $pages=inspectCatalog($file,$lang,$expected);
  }finally{unlink($file);}
  echo "PASS $lang #{$saved['id']} HTML and $pages PDF pages\n";
 }
}
