<?php
declare(strict_types=1);
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Seo\PageElements;
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfOrder.php';
function ok7(bool $ok,string $what):void{if(!$ok)throw new RuntimeException($what);}
require_once __DIR__.'/support/Navigation33.php';
require_once __DIR__.'/support/Cluster33.php';
$run=fn($service,$data,$lang='en')=>Executor::run($service,$data,7,$lang,['url'=>'https://example.org/page']);
$keys=['A22'=>'alternate_errors','N10'=>'return_errors','A31'=>'canonical_errors','N15'=>'translation_canonical_errors'];
$cases=cluster33();
$pages=0;
foreach(['en','ru','ua'] as $lang)foreach($cases as $name=>$data){
 $schema=str_starts_with($name,'profile');
 $result=$run($schema?'schema':'internal_links',$data,$lang);
 $rows=array_column($result['checks'],null,'code');
 $saved=['id'=>42,'created_at'=>'2026-11-07 12:00:00','result'=>$result];
 $html=html_entity_decode(strip_tags(View::render($saved,$lang)),ENT_QUOTES|ENT_HTML5,'UTF-8');
 $expected=['#42'];
 $fields=$schema?array_fill_keys(array_map(fn($n)=>sprintf('L%02d',$n),range(1,14)),'profile_issues'):$keys;
 if($schema){
  ok7($result['detail']['schema_input_sha256']===hash('sha256',$data['html']),'source');
  ok7($rows['SCHEMA_SYNTAX']['status']===match($name){'profile_broken'=>'ISSUE','profile_absent'=>'NOT_APPLICABLE',default=>'PASS'},'syntax');
 }
 foreach($fields as $id=>$field){
  $n=match($name){'profile_before','locale_before'=>1,'profile_after','locale_after'=>0,'locale_unknown'=>$id==='A31'?0:null,default=>null};
  $c=$rows[$id];
  ok7($c['status']===match($n){1=>'NEEDS_REVIEW',0=>'OBSERVED',null=>'NOT_MEASURED'},"$name $id status ".$c['status']);
  if(!$schema||$n!==null)ok7($c['evidence'][$field]===$n,"$id number");
  $expected[]=$id;
  if($schema&&$n===null){ok7(!isset($c["evidence"]["profile_issues"]),"no phantom profile");continue;}
  $expected[]=$tip=PageElements::texts($lang)[$id];
  ok7(str_contains($html,$tip),"$lang $id advice");
  if($n!==null){
   $expected[]=$label=PageElements::labels($lang)[$field];
   ok7(str_contains($html,$label.': '.$n),"$lang $id summary");
  }
 }
 $file=tempnam(sys_get_temp_dir(),'cluster');
 try{
  file_put_contents($file,Pdf::render($saved,$lang));
  $pages+=inspectCatalog($file,$lang,$expected);
  if(isset($argv[1]))copy($file,"$argv[1]/$lang-$name.pdf");
 }finally{unlink($file);}
 echo "PASS $lang $name HTML PDF\n";
}
echo "PASS $pages pages\n";
$pair=$cases['locale_after'];
$cluster=$pair['page_review']['locale_cluster'];
$trans=$cluster['translations'][0];
foreach([null,[],['language'=>'en_UK']+$cluster,['unexpected'=>true]+$cluster,
 ['translations'=>array_fill(0,9,$trans)]+$cluster,['translations'=>[$trans,$trans]]+$cluster,
 ['translations'=>[['language'=>'EN']+$trans]]+$cluster,
 ['translations'=>[['html'=>null]+$trans]]+$cluster,
 ['translations'=>[['url'=>'https://example.org/page']+$trans]]+$cluster,
 ['translations'=>[['url'=>'ftp://example.org/uk']+$trans]]+$cluster] as $invalid){
 try{$run('internal_links',['page_review'=>['locale_cluster'=>$invalid]]+$pair);throw new RuntimeException('Bad cluster accepted');}catch(InvalidArgumentException){}
}
foreach(['<link rel="canonical" href="/page">'=>'A31','<link rel="alternate" hreflang="EN" href="https://example.org/page">'=>'A22',
 '<link rel="alternate" hreflang="en_US" href="/us">'=>'A22'] as $extra=>$id){
 $rows=array_column($run('internal_links',['html'=>str_replace('</head>',$extra.'</head>',$pair['html'])]+$pair)['checks'],null,'code');
 ok7($rows[$id]['status']==='NEEDS_REVIEW',"duplicate or invalid $id");
}
$inspect=fn($html)=>array_column($run('schema',['html'=>$html])['checks'],null,'code');
$script=fn($v)=>'<script type="application/ld+json">'.json_encode($v,JSON_THROW_ON_ERROR).'</script>';
$valid=$script(['@type'=>['Product','https://schema.org/Product'],'name'=>'Tea','image'=>'/a.jpg']);
ok7($inspect($valid)['L03']['evidence']['nodes']===1,'repeated type');
ok7($inspect('<template>'.$valid.'</template>')['L03']['status']==='NOT_MEASURED','template');
ok7($inspect($valid.$cases['profile_broken']['html'])['L03']['status']==='NOT_MEASURED','broken second block');
ok7($inspect($valid.$script(['@type'=>'Product','name'=>'  ','image'=>false]))['L03']['evidence']['profile_issues']===2,'partial product');
ok7($inspect($script(['@type'=>'Offer','price'=>0,'priceCurrency'=>'eur']))['L04']['status']==='NEEDS_REVIEW','currency');
ok7($inspect($script(['@type'=>'AggregateRating','ratingValue'=>4,'ratingCount'=>2]))['L05']['status']==='OBSERVED','alternative count');
echo "PASS invalid input, conflicts, mixed blocks and alternative counts\n";
