<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Seo\PageElements;
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfOrder.php';
function ok7(bool $ok,string $what):void{if(!$ok)throw new RuntimeException($what);}
require_once __DIR__.'/support/Eight33.php';
function eightRun(array $d,string $lang='en'):array {
 return Executor::run(isset($d['topic_map'])?'internal_links':'schema',$d,7,$lang,['url'=>'https://example.org/page']);
}
$cases=eight33(7);$pages=0;
foreach(['en','ru','ua'] as $lang)foreach($cases as $name=>$d){
 $r=eightRun($d,$lang);$rows=array_column($r['checks'],null,'code');
 $saved=['id'=>42,'created_at'=>'2026-11-07 12:00:00','result'=>$r];
 $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
 $fields=isset($d['topic_map'])?['E02'=>'unreachable_pages','E05'=>'missing_hub_links','E09'=>'review_anchors']:
  array_fill_keys(['M11','M17','M18','M19','M22'],'review_errors');
 $expected=['#42'];
 foreach($fields as $id=>$key){
  $n=$name==='topic_unknown'?null:(int)(str_ends_with($name,'before')&&$id!=='M22');
  $c=$rows[$id];
  ok7($c['status']===($n===null?'NOT_MEASURED':($n?'NEEDS_REVIEW':'OBSERVED')),"$name $id state");
  ok7(($c['evidence'][$key]??null)===$n,"$name $id result");
  $expected[]=$id;$expected[]=$tip=PageElements::texts($lang)[$id];
  ok7(str_contains($html,$tip),"$lang $id advice");
  if($n!==null){
   $expected[]=$label=PageElements::labels($lang)[$key];
   ok7(str_contains($html,$label.': '.$n),"$lang $id counts");
  }
  if(in_array($id,['M11','M18','M22'],true))ok7($c['evidence']['provider_verified']===false,"$id source");
 }
 $file=tempnam(sys_get_temp_dir(),'eight');
 try{
  file_put_contents($file,Pdf::render($saved,$lang));
  $pages+=inspectCatalog($file,$lang,$expected);
 }finally{unlink($file);}
 echo "PASS $lang $name HTML PDF\n";
}
echo "PASS $pages pages\n";
$testCount=0;
$inspect=static function(array $d,string $id,string $key,mixed $expected)use(&$testCount){
 $c=array_column(eightRun($d)['checks'],null,'code')[$id];
 ok7(($key==='status'?$c['status']:($c['evidence'][$key]??null))===$expected,"$id $key ".json_encode($expected));$testCount++;
};
$reject=static function(array $d)use(&$testCount){
 try{eightRun($d);throw new RuntimeException('bad data accepted');}
 catch(InvalidArgumentException $e){ok7(in_array($e->getMessage(),['INVALID_HTML_INPUT','INVALID_SERVICE_INPUT'],true),$e->getMessage());$testCount++;}
};
$base=$cases['reference_after'];
foreach(['M11','M18','M22'] as $id){
 foreach(['project'=>'99','factor'=>'wrong','source'=>'another','row_count'=>0,'sha256'=>'bad','max_age_seconds'=>1] as $k=>$v){
  $d=$base;$d['schema_review']['exports'][$id]['manifest'][$k]=$v;$reject($d);
 }
 $d=$base;$d['schema_review']['exports'][$id]['json'].=' ';$reject($d);
}
foreach(['feed_price'=>'1','stock_status'=>'OutOfStock','funnel'=>[2,2,2,1]] as $k=>$v){
 $d=$base;$d['schema_review'][$k]=$v;$reject($d);
}
foreach(['event'=>'e1','cohort'=>'other','stage'=>'cart','at'=>'2026-01-02T00:00:00Z'] as $key=>$v){
 $d=$base;$entry=&$d['schema_review']['exports']['M22'];
 $decoded=json_decode($entry['json'],true);
 $decoded['rows'][3][$key]=$v;
 $entry['json']=json_encode($decoded);
 $entry['manifest']['sha256']=hash('sha256',$entry['json']);unset($entry);$reject($d);
}
$d=$base;$d['schema_review']['compatibility']['pairs'][0]['sku']='unrelated';
$inspect($d,'M19','unknown_pairs',1);$inspect($d,'M19','status','NOT_MEASURED');
$d=$base;$d['schema_review']['compatibility']['pairs'][]=$d['schema_review']['compatibility']['pairs'][0];$reject($d);
$d=$base;$d['schema_review']['seller_pages'][0]['name']='Another';$inspect($d,'M17','seller_conflicts',1);
foreach(['https://example.org/page','https://example.org/contacts','https://different.example/terms'] as $url){
 $d=$base;$d['schema_review']['seller_pages'][0]['url']=$url;$reject($d);
}
$d=$cases['topic_before'];$d['topic_map'][1]['links']=['https://example.org/b','https://example.org/b'];
$inspect($d,'E02','unreachable_pages',0);$inspect($d,'E05','missing_hub_links',1);
$d['topic_map'][1]['topic']='other';$inspect($d,'E02','unreachable_pages',1);
$d=$cases['topic_after'];$d['topic_map'][1]['hub']=true;
$inspect($d,'E02','status','NOT_MEASURED');$inspect($d,'E05','hub_errors',1);
$d=$cases['topic_before'];$d['html'].='<a href="/b" hidden>Hidden</a>';$inspect($d,'E02','unreachable_pages',1);
$d=$cases['topic_after'];$d['topic_map'][]=$d['topic_map'][1];$reject($d);
$d=$cases['topic_after'];$d['topic_map'][1]['links']=['https://outside.example/a'];$reject($d);
$d=$cases['topic_after'];unset($d['topic_map'][2]['links']);$reject($d);
foreach([['Car','Automobile',0],['Автомобіль','Машина',0],['Доставка','Доставка заборонена',1],['Delivery','No delivery',1],['Цена','Стоимость',0],['Авто','Автодоставка',1],['Авто','Стиральная машина',1],['Доставка','Доставка запрещена',1]] as [$anchor,$title,$n]){
 $d=$cases['topic_after'];$d['html']='<a href="/a">'.$anchor.'</a>';$d['target_titles'][0]['title']=$title;
 $inspect($d,'E09','review_anchors',$n);
}
$d['target_titles'][0]['approved_labels']=['Доставка'];$inspect($d,'E09','review_anchors',1);
echo "PASS $testCount focused boundaries\n";
