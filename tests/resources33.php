<?php
declare(strict_types=1);
use AIVisiory\Seo\{PageElements,HtmlSignals,FactorPresentation};
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,ServiceInputProtocol};
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/Resources33.php';
require_once __DIR__.'/support/PdfOrder.php';
function resourcesRun(array $data,string $lang='en'):array {
 return Executor::run('page_seo',ServiceInputProtocol::normalize('page_seo',$data),7,$lang,['url'=>'https://example.org/page']);
}
foreach(['en','ru','ua'] as $lang)foreach(resources33() as $name=>$data){
 $n=(int)($name==='corrected');
 $result=resourcesRun($data,$lang);
 $saved=['id'=>42,'created_at'=>'2026-12-19 00:00:00','result'=>$result];
 $html=pdfCompact(html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
 $tmp=tempnam(sys_get_temp_dir(),'resources');
 try{
  file_put_contents($tmp,Pdf::render($saved,$lang));
  $pdf=pdfCompact((string)shell_exec('pdftotext -raw '.escapeshellarg($tmp).' -'));
 }finally{unlink($tmp);}
 $checks=array_column($result['checks'],null,'code');
 foreach([
  'D07'=>['contact_link_candidates'=>$n],'D08'=>['privacy_link_count'=>$n],'D09'=>['terms_link_count'=>$n],
  'C11'=>['webp_src_references'=>$n,'modern_picture_type_declarations'=>$n,'modern_srcset_count'=>2*$n,'bmp_or_tiff_references'=>1-$n],
  'C12'=>['image_count'=>1,'lazy_loading_attribute_count'=>$n],
  'C19'=>['third_party_script_references'=>1-$n,'unresolved_script_count'=>0],
  'C16'=>['net_html_bytes'=>100,'net_js_bytes'=>$n?20:40,'net_css_bytes'=>$n?30:35,'net_code_bytes'=>$n?150:175],
  'C20'=>['net_requests'=>$n?4:7,'net_failures'=>$n?0:2],
 ] as $id=>$expected){
  $c=FactorPresentation::check($checks[$id],$lang);
  $state=$n?'OBSERVED':match($id[0]){'D'=>'NOT_MEASURED',default=>in_array($id,['C11','C19','C20'])?'NEEDS_REVIEW':'OBSERVED'};
  pdfCheck($c['status']===$state,"$name $id ".$c['status']);
  pdfCheck($c['source']===(isset($expected['net_requests'])||isset($expected['net_code_bytes'])?'USER_IMPORTED_DATA':'HTML_ONLY'),$id);
  $words=[$c['recommendation'],$c['limitation']];
  foreach($expected as $key=>$value){
   pdfCheck(($c['evidence'][$key]??null)===$value,"$id $key");
   $words[]=PageElements::labels($lang)[$key];
  }
  foreach($words as $word){
   pdfCheck($word!==''&&str_contains($html,pdfCompact($word)),"$lang HTML $id $word");
   pdfCheck(str_contains($pdf,pdfCompact($word)),"$lang PDF $id $word");
  }
 }
 echo "PASS resources $lang $name 8 factors HTML PDF\n";
}
$d=resources33()['corrected'];
$url=$d['url'];
$sample=HtmlSignals::inspect($d['html'],$url);
pdfCheck($sample['images']['lazy_loaded']===1,'lazy');
array_walk_recursive($sample,static function($value,$key){if($key==='images_without_lazy_loading')pdfCheck($value===0,'consistent lazy count');});
foreach(['<a href="/a">Политика конфиденциальности</a><a href="/b">Условия использования</a><a href="tel:123">Phone</a>',
 '<a href="/a">Політика конфіденційності</a><a href="/b">Умови використання</a><a href="mailto:hello@example.org">Mail</a>'] as $links){
 $m=HtmlSignals::inspect($links,$url)['markup_observations'];
 foreach(['contact','privacy','terms'] as $k)pdfCheck($m[$k.'_link_count']===1,$k);
}
$m=HtmlSignals::inspect('<base href="https://cdn.example.org/"><script src="app.js"></script><script src="https://example.org/a.js"></script><script src="bad ref"></script><script type="application/ld+json" src="//other.org/x"></script><a href="/?q=privacy">Search</a><a href="javascript:void(0)">Terms</a><a href="tel:">Phone</a>',$url)['markup_observations'];
foreach(['third_party_script_count'=>1,'unresolved_script_count'=>1,'contact_link_count'=>0,'privacy_link_count'=>0,'terms_link_count'=>0] as $key=>$value)pdfCheck($m[$key]===$value,$key);
$row=$d['page_capture']['network'][0];
foreach([null,[$row+['cookie'=>'x']],array_fill(0,1001,$row),['key'=>$row],[['bytes'=>1]],...array_map(fn($a)=>[$a+$row],[['type'=>'bad'],['status'=>80],['status'=>600],['bytes'=>-1],['bytes'=>1000000001],['bytes'=>1.5],['bytes'=>'100']])] as $bad){
 $d['page_capture']['network']=$bad;
 try{resourcesRun($d);}catch(InvalidArgumentException){continue;}
 throw new RuntimeException('accepted invalid network');
}
$d['page_capture']['network']=array_fill(0,1000,['bytes'=>1000000000]+$row);
$c=array_column(resourcesRun($d)['checks'],null,'code');
pdfCheck($c['C16']['evidence']['net_code_bytes']===1000000000000&&$c['C20']['evidence']['net_requests']===1000,'bounds');
$d['page_capture']['network']=[];
$d['html']='<html><body>Empty</body></html>';
$c=array_column(resourcesRun($d)['checks'],null,'code');
foreach(['C12','C16','C20'] as $id)pdfCheck($c[$id]['status']==='NOT_MEASURED',$id);
unset($d['page_capture']['network']);
$c=array_column(resourcesRun($d)['checks'],null,'code');
pdfCheck(!isset($c['C16'])&&!isset($c['C20']),'no false network counts');
echo "PASS negative, boundary, localization, missing data and duplicate request checks\n";
