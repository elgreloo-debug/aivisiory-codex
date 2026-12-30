<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
use AIVisiory\ServiceWorkbench\Executor;
$target='https://example.org/catalog/item?type=disc#spec';
$graph=[['@type'=>'Product','name'=>'Parts','image'=>['https://example.org/catalog/photo.jpg']],
 ['@type'=>'ItemList','itemListElement'=>[['@type'=>'ListItem','position'=>1,'item'=>$target]]]];
foreach([
 ['','item?type=disc#spec','photo.jpg',true,true],
 ['<base href="/shop/">','item?type=disc#spec','photo.jpg',false,false],
 ['<base href="/shop/">','../catalog/item?type=disc#spec','../catalog/photo.jpg',true,true],
 ['<base href="https://cdn.example.org/">','/catalog/item?type=disc#spec','/catalog/photo.jpg',false,false],
 ['','item?type=disc#other','photo.jpg',false,true],
 ['','item?type=drum#spec','photo.jpg',false,true],
 ['',$target,'photo.jpg?other=1',true,false],
 ['','//EXAMPLE.org:443/catalog/item?type=disc#spec','//example.org/catalog/photo.jpg',true,true],
 ['','mailto:test@example.org','data:,sample',false,false],
] as $i=>[$base,$href,$src,$linkOK,$imageOK]){
 $html='<html><head>'.$base.'<title>Parts</title><script type="application/ld+json">'.json_encode(['@graph'=>$graph],JSON_THROW_ON_ERROR)
  .'</script></head><body><h1>Parts</h1><img src="'.$src.'" alt="Disc"><a href="'.$href.'">Item</a></body></html>';
 $data=['html'=>$html,'schema_review'=>['store'=>true,'category'=>'Parts','catalog'=>$target,'checkout'=>$target]];
 $result=Executor::run('schema',$data,7,'en',['url'=>'https://example.org/catalog/index']);
 foreach(['M08'=>$linkOK,'M20'=>$linkOK,'M21'=>$linkOK,'M06'=>$imageOK] as $id=>$ok){
  $check=$result['detail']['schema_factor_observations'][$id];
  if($check['status']!==($ok?'OBSERVED':'NEEDS_REVIEW'))throw new RuntimeException("Case $i $id ".$check['status']);
 }
}
echo "PASS 36 store link and product image checks\n";
