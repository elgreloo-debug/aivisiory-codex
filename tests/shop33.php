<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Seo\PageElements;
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfOrder.php';
function ok7(bool $ok,string $what):void{if(!$ok)throw new RuntimeException($what);}
require_once __DIR__.'/support/Shop33.php';
require_once __DIR__."/support/StoreFlow33.php";
$ids=array_merge(['L15','A24'],array_map(fn($i)=>sprintf('M%02d',$i),range(1,22)));
$run=fn($data,$lang='en')=>Executor::run('schema',$data,7,$lang,['url'=>'https://example.org/page']);
$pages=0;
foreach(['en','ru','ua'] as $lang)foreach(shop33()+storeFlow33() as $name=>$data){
 $result=$run($data,$lang);
 $rows=array_column($result['checks'],null,'code');
 $saved=['id'=>42,'created_at'=>'2026-11-07 12:00:00','result'=>$result];
 $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
 $expected=['#42'];
 foreach($ids as $id){
  $n=match($name){'flow_after'=>0,'flow_before'=>(int)in_array($id,['M12','M13','M14','M20','M21'],true),'shop_before'=>$id==='A24'?2:1,'shop_after'=>0,'shop_broken'=>$id==='A24'?1:null,default=>null};
  $c=$rows[$id];
  ok7($c['status']===($n===null?'NOT_MEASURED':($n?'NEEDS_REVIEW':'OBSERVED')),"$name $id state ".$c['status']);
  ok7($c['evidence']['review_errors']===$n,"$name $id count ".$c['evidence']['review_errors']);
  ok7($c['evidence']['html_sha256']===hash('sha256',$data['html']),"$id source");
  $expected[]=$id;
  $expected[]=$tip=PageElements::texts($lang)[$id];
  ok7(str_contains($html,$tip),"$lang $id advice");
  if($n!==null){
   $expected[]=$label=PageElements::labels($lang)['review_errors'];
   ok7(str_contains($html,$label.': '.$n),"$lang $id summary");
  }
 }
 $file=tempnam(sys_get_temp_dir(),'store');
 try{
  file_put_contents($file,Pdf::render($saved,$lang));
  $pages+=inspectCatalog($file,$lang,$expected);
 }finally{unlink($file);}
 echo "PASS $lang $name HTML PDF\n";
}
echo "PASS $pages pages\n";
$case=static function($nodes,$body='<p>Tea</p>',$r=['store'=>true])use($run){
 $s='<script type="application/ld+json">'.json_encode(['@graph'=>$nodes],JSON_THROW_ON_ERROR).'</script>';
 return array_column($run(['html'=>$s.$body,'schema_review'=>$r])['checks'],null,'code');
};
$assertions=0;
$check=static function($rows,$id,$expected)use(&$assertions){
 ok7($rows[$id]['evidence']['review_errors']===$expected,"$id expected ".var_export($expected,true));
 $assertions++;
};
$service=['@type'=>'https://schema.org/Service','name'=>'Tea','provider'=>['name'=>'Team']];
$check($case([$service],'<p>Teapot</p>'),'A24',1);
$check($case([$service],'<p>Tea!</p>'),'A24',0);
$check($case([$service],'<style>Tea</style><p>Other</p><p hidden>Tea</p>'),'A24',1);
$check($case([$service],'<p>Tea</p>',['expected_types'=>['Brand']]),'L15',1);
$check($case([['@type'=>'FutureType']]),'L15',null);
$check($case([['@type'=>'FutureType']]),'A24',null);
$check($case([$service,array_diff_key($service,['provider'=>1])]),'L15',1);
try{$case([$service],str_repeat('<script type="application/ld+json">{}</script>',100));throw new RuntimeException('block limit');}
catch(InvalidArgumentException $e){ok7($e->getMessage()==='TOO_MANY_JSONLD_BLOCKS','block limit');$assertions++;}
$check($case([['@type'=>false]]),'A24',1);
foreach(AIVisiory\Seo\SchemaReview::EXTRA as $type=>$fields){
 $node=['@type'=>$type];
 foreach($fields as $key)$node[$key]=match($key){
  'url','contentUrl'=>'https://example.org/page','hasVariant','itemListElement'=>[['name'=>'Tea']],default=>'Tea'
 };
 $check($case([$node]),'L15',0);
 foreach($fields as $key)$check($case([array_diff_key($node,[$key=>true])]),'L15',1);
}
$a=['@type'=>'Offer','price'=>1];$b=['@type'=>'Offer','priceCurrency'=>'USD'];
$check($case([$a,$b]),'M05',2);
$p=['@type'=>'Product','name'=>'Tea','sku'=>'T','offers'=>[$a,$b]];
$check($case([$p]),'M05',2);
$check($case([$p,$p]),'M01',null);
$check($case([$p,$p],'<p>Tea</p>',['store'=>true,'stock_sku'=>'T','stock_status'=>'InStock']),'M18',null);
$check($case([$p],'<p>Tea</p>',['store'=>true,'feed_sku'=>'T','feed_price'=>'1','feed_currency'=>'USD']),'M11',null);
$check($case([$p],'<p>Tea</p>',['store'=>true,'funnel'=>[0,0,0,0]]),'M22',null);
$check($case([$p],'<form id="a"><input type="email" name="x"><button>Submit</button></form><form id="a"></form>',['store'=>true,'quote'=>'a']),'M13',1);
foreach([['expected_types'=>['Other']],['expected_types'=>['Service','Service']],['store'=>false],['funnel'=>[1,1,1,1]],['store'=>true,'feed_sku'=>'S'],['store'=>true,'funnel'=>[1,1,-1,0]],['store'=>true,'catalog'=>'javascript:void(0)'],['store'=>true,'extra'=>1]] as $r){
 try{$case([$service],'<p>Tea</p>',$r);throw new RuntimeException('bad input accepted');}
 catch(InvalidArgumentException $e){ok7($e->getMessage()==='INVALID_SERVICE_INPUT','reason');$assertions++;}
}
echo "PASS $assertions boundary checks\n";
$flow=storeFlow33()['flow_after'];
$probe=static function($d,$id,$n)use($run,$check){
 $rows=array_column($run($d)['checks'],null,'code');
 $check($rows,$id,$n);
 ok7($rows[$id]['source']==='USER_IMPORTED_DATA','log origin');
};
foreach(['registration'=>'M12','quote'=>'M13','lead'=>'M14'] as $key=>$id){
 foreach([[0,'receipt','wrong'],[0,'status',201],[1,'total',0],[1,'status',202],[2,'receipt','other'],[2,'status',500],[2,'request','unrelated'],[2,'total',2]] as [$i,$field,$v]){
  $d=$flow;$d['schema_review']['journeys'][$key]['steps'][$i][$field]=$v;$probe($d,$id,1);
 }
 $d=$flow;$d['schema_review']['journeys'][$key]['form']='wrong';$probe($d,$id,1);
 foreach(['<fieldset disabled><input type="email" name="contact"></fieldset>'=>1,
  '<fieldset disabled><legend><input type="email" name="contact"></legend></fieldset>'=>0,
  '<input type="email" form="missing" name="contact">'=>1,
  '<input type="EMAIL" name="contact" readonly>'=>1,
  '<input type="EMAIL" name="contact">'=>0] as $replacement=>$n){
  $d=$flow;$d['html']=str_replace('<input type="email" name="contact">',$replacement,$d['html']);$probe($d,$id,$n);
 }
}
foreach([['catalog','links',[],'M20'],['catalog','status',503,'M20'],['catalog','received_sku','T2','M20'],['checkout','url','https://example.org/other','M21'],['checkout','status',404,'M21'],['quote','received_sku','T2','M13']] as [$key,$field,$v,$id]){
 $d=$flow;$d['schema_review']['journeys'][$key][$field]=$v;$probe($d,$id,1);
}
foreach([['quote','quantity',0],['lead','steps',[]],['catalog','url','file:///tmp/x'],['lead','extra','private'],['checkout','status','200'],['lead','request','quote']] as [$key,$field,$v]){
 $d=$flow;$d['schema_review']['journeys'][$key][$field]=$v;
 try{$run($d);throw new RuntimeException('invalid log');}
 catch(InvalidArgumentException $e){ok7($e->getMessage()==='INVALID_SERVICE_INPUT','input');$assertions++;}
}
echo "PASS $assertions total boundary checks\n";
