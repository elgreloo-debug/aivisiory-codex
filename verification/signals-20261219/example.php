<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once 'src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Executor,ServiceInputProtocol};
preg_match('/```json\s*(.*?)\s*```/s',file_get_contents(__DIR__.'/acceptance.md'),$m);
$d=json_decode($m[1],true,512,JSON_THROW_ON_ERROR);
foreach([0,1] as $i){
 if($i){
  $d['html']=str_replace('Чай с мятой и лимоном','Чай, чай с мятой',$d['html']);
  $d['page_capture']['review_days']=10;
 }
 $r=Executor::run('page_seo',ServiceInputProtocol::normalize('page_seo',$d),7,'ru',['url'=>$d['url']]);
 $e=array_column($r['checks'],'evidence','code');
 foreach(['B06'=>['secondary_found'=>2-$i,'secondary_missing'=>$i?'2':'—'],'B13'=>['phrase_repeats'=>$i],
  'B11'=>['declared_age_days'=>17,'capture_issues'=>$i],'C13'=>['cache_ttl_seconds'=>600],
  'C15'=>['font_preloads'=>1],'D12'=>['citation_targets'=>1],'H11'=>['menu_links_checked'=>2,'menu_conflicts'=>0],
  'G01'=>['deny_gptbot'=>1,'capture_issues'=>1,'bot_unknown'=>0]] as $id=>$facts)
  foreach($facts as $key=>$value)if(($e[$id][$key]??null)!==$value)throw new RuntimeException("Mismatch $id $key");
 echo "PASS guide example $i all eight factors\n";
}
