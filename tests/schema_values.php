<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\Executor;
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
$check=function(array $nodes,string $lang='en',string $extra=''):array {
 $html='<html><head><script type="application/ld+json">'.json_encode(['@graph'=>$nodes],JSON_THROW_ON_ERROR).'</script>'.$extra.'</head><body>Shop</body></html>';
 return array_column(Executor::run('schema',['html'=>$html],7,$lang,['url'=>'https://example.org/'])['checks'],null,'code');
};
$product=['@type'=>'Product','name'=>'Tea','description'=>'Black tea','image'=>['@type'=>'ImageObject','url'=>'/tea.jpg']];
$shop=['@type'=>'LocalBusiness','name'=>'Shop','address'=>['@type'=>'PostalAddress','addressLocality'=>'Kyiv'],
 'openingHoursSpecification'=>['@type'=>'OpeningHoursSpecification','dayOfWeek'=>'Monday','opens'=>'21:00','closes'=>'02:00'],
 'additionalType'=>'https://schema.org/Store'];
$offer=['@type'=>'Offer','price'=>12,'priceCurrency'=>'UAH'];
$expected=['G30','H13','N04','N05','N06','N12'];
foreach(['en','ru','ua'] as $lang){
 $ok=$check([$product,$shop,$offer],$lang);
 $bad=$check([$product,['image'=>[]]+$product,$shop,['address'=>[],'openingHours'=>'Mo 29:30-20:00','additionalType'=>'???']+$shop,
  $offer,['priceCurrency'=>'ZZZ']+$offer],$lang);
 foreach($expected as $id){
  if($ok[$id]['status']!=='OBSERVED'||!$ok[$id]['recommendation']||$bad[$id]['status']!=='NEEDS_REVIEW'||
    $bad[$id]['evidence']['review_errors']!==($id==='G30'?3:1))throw new RuntimeException("$lang $id");
 }
}
$invalid=$check([$product],'en','<script type="application/ld+json">{</script>');
if($invalid['G30']['evidence']['syntax_faults']!==1||$invalid['H13']['status']!=='NOT_MEASURED')throw new RuntimeException('invalid graph');
$absent=$check([]);
foreach($expected as $id)if($absent[$id]['status']!=='NOT_MEASURED')throw new RuntimeException("missing $id");
echo "PASS schema values, mixed entities, missing evidence and malformed graph across three languages\n";
