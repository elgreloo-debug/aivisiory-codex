<?php
declare(strict_types=1);
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Executor;
$base=json_decode(file_get_contents(__DIR__.'/shop_after.json'),true,32,JSON_THROW_ON_ERROR);
$inspect=static function($d){
 $r=Executor::run('schema',$d,7,'ru',['url'=>'https://example.org/page']);
 return array_column($r['checks'],null,'code');
};
$reference=$inspect($base);
$check=static function($d,$id,$errors)use($inspect,$reference){
 $c=$inspect($d)[$id];
 $e=$c['evidence'];
 if($e['review_errors']!==$errors||$c['status']!==($errors===null?'NOT_MEASURED':($errors?'NEEDS_REVIEW':'OBSERVED'))
  ||$reference[$id]['status']!=='OBSERVED'||$e['html_sha256']!==hash('sha256',$d['html'])
  ||($e['html_sha256']===$reference[$id]['evidence']['html_sha256']&&$e['review_sha256']===$reference[$id]['evidence']['review_sha256']))
  throw new RuntimeException($id.' mismatch '.json_encode($c));
 echo 'PASS '.$id.' '.($errors??'unknown').PHP_EOL;
};
foreach([
 ['L15','"provider":"ABC"','"provider":false',1],
 ['A24','Shipping ABC Tea','ABC Tea',1],
 ['M01','<title>Tea shop','<title>Shop',1],
 ['M02','Green leaves</p>','Green</p>',1],
 ['M03','"value":0','"value":false',1],
 ['M04','InStock','InStock99',1],
 ['M05','"USD"','"usd"',1],
 ['M06','alt="Leaves"','alt=""',1],
 ['M07','"author":"Sam"','"author":null',1],
 ['M08','>Tea</a>','></a>',1],
 ['M09','</head>','<link rel="canonical" href="https://example.org/page"></head>',1],
 ['M10','"variesBy":"size"','"variesBy":[]',1],
 ['M11','"price":0','"price":0.01',1],
 ['M12','id="register"','id="signup"',1],
 ['M13','id="quote"','id="request"',1],
 ['M14','id="lead"','id="contact"',1],
 ['M15','"addressCountry":"US"','"addressCountry":""',1],
 ['M16','"merchantReturnLink"','"other"',1],
 ['M17','help@example.org Green','Green',1],
 ['M18','InStock','OutOfStock',1],
 ['M19','"sku":"T2"','"sku":"T1"',1],
 ['M20','>Catalog</a>','></a>',1],
 ['M21','>Buy</a>','></a>',1],
] as [$id,$from,$to,$n]){
 $d=$base;
 $d['html']=str_replace($from,$to,$d['html'],$count);
 if(!$count)throw new RuntimeException($id.' missing fixture');
 $check($d,$id,$n);
}
foreach([[5,6,3,2],[3,3,3,4],[1,2,3,4],[2,2,0,0]] as $i=>$f){
 $d=$base;$d['schema_review']['funnel']=$f;
 $check($d,'M22',[1,1,3,0][$i]);
}
if(array_intersect_key($reference['M22']['evidence'],array_flip(['cart_loss','checkout_loss','order_loss']))!==['cart_loss'=>20,'checkout_loss'=>10,'order_loss'=>5])throw new RuntimeException('losses');
$d=$base;
unset($d['schema_review']);
foreach(['M08','M09','M11','M12','M13','M14','M18','M20','M21','M22'] as $id)$check($d,$id,null);
foreach(['A24','L15','M01','M02','M03','M04','M05','M06','M07','M10','M15','M16','M17','M19'] as $id)$check($d,$id,0);
