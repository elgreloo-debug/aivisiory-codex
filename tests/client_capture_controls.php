<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/Seo/PageCapture.php';
require_once __DIR__.'/../src/Seo/PageElements.php';
require_once __DIR__.'/../src/Seo/PageFocus.php';
require_once __DIR__.'/../src/Audit/HttpEvidence.php';
use AIVisiory\Seo\PageCapture;
$address='https://example.org/item';
foreach([false,true] as $bad){
 $html='<html><head><title>'.($bad?'Page not found':'Brake disc').'</title><meta name="viewport" content="width=device-width"><meta property="article:modified_time" content="'.($bad?'2020-01-01':'2026-01-01').'"><link rel="preload" as="font" href="/f.woff2" '.($bad?'':'crossorigin').'></head><body><h1>'.($bad?'Page not found':'Brake disc').'</h1><nav><a href="/">'.($bad?'here':'Home').'</a></nav><p>'.($bad?'Parts parts':'Steel wheels').'</p><blockquote cite="'.($bad?'':'https://example.org/reference').'">Material</blockquote></body></html>';
 $desktop=['url'=>$address,'html'=>$bad?str_replace('Page not found','Detail',$html):$html,'width'=>1280,'scroll_width'=>1280];
 $capture=['url'=>$address,'desktop'=>$desktop,'mobile'=>array_replace($desktop,['width'=>390,'scroll_width'=>$bad?800:390]),
 'disabled'=>array_replace($desktop,['html'=>$bad?'<html><head><title>Empty</title></head><body>Enable JavaScript</body></html>':$html]),
 'primary_keyword'=>'brake disc','secondary_keywords'=>['wheels'],'review_days'=>90,
 'robots'=>['url'=>'https://example.org/robots.txt','status'=>200,'body'=>"User-agent: *\nDisallow: ".($bad?'/item':'/draft')."\n"],
 'observations'=>[['url'=>$address,'status'=>200,'at'=>'2026-01-09T00:00:00Z'],['url'=>$address,'status'=>$bad?503:200,'at'=>'2026-01-10T00:00:00Z']]];
 $http=['status'=>200,'headers'=>['cache-control'=>[$bad?'max-age=invalid':'max-age=600']],'observed_at'=>'2026-01-10T00:00:00Z'];
 $rows=PageCapture::analyze($address,['html'=>$html,'page_capture'=>$capture],$http,'en');
 $run=AIVisiory\ServiceWorkbench\Executor::run('page_seo',['html'=>$html,'page_capture'=>$capture,'http_evidence'=>$http],1,'en',['url'=>$address]);
 foreach(['C15','D12','H11','G02'] as $code){
  $matching=array_values(array_filter($run['checks'],static fn($item)=>$item['code']===$code));
  if(count($matching)!==1||$matching[0]['source']!=='USER_IMPORTED_DATA'||isset($run['detail']['html_factor_observations'][$code]))
    throw new RuntimeException('Duplicate or lost capture source '.$code);
 }
 $reports[]=array_column($rows,null,'code');
}
$ids=[];
function checkCapture(string $id,int $issues,array $reports):void{
 global $ids;
 if(isset($ids[$id]))throw new RuntimeException('Repeated '.$id);
 foreach([0,$issues] as $i=>$want){
  $r=$reports[$i][$id];
  if($r['status']!==($want?'NEEDS_REVIEW':'OBSERVED')||$r['source']!=='USER_IMPORTED_DATA'
     ||$r['evidence']['capture_issues']!==$want||!$r['recommendation'])throw new RuntimeException($id);
 }
 $ids[$id]=true;
}
foreach(['A02'=>1,'A20'=>1,'A34'=>3,'A15'=>3,'A16'=>1,'A17'=>2,'A25'=>2,'C15'=>1,
 'B11'=>1,'B06'=>1,'D12'=>1,'H11'=>1,'G01'=>4,'G02'=>1,'C13'=>1,'B05'=>1,'B12'=>2] as $id=>$issues)
 checkCapture($id,$issues,$reports);
$repeat=PageCapture::analyze($address,['html'=>str_replace('Parts parts','Brake disc brake disc',$html),'page_capture'=>$capture],$http,'en');
checkCapture('B13',1,[$reports[0],array_column($repeat,null,'code')]);
require_once __DIR__.'/../src/Seo/TopicMap.php';
require_once __DIR__.'/../src/Seo/PageBrief.php';
$destination='https://example.org/wheels';
$brief=['sections'=>['Equipment'],'landings'=>[['url'=>$destination,'phrase'=>'wheels']],'category_path'=>['Shop','Parts']];
$map=[['url'=>$address,'topic'=>'tyres','hub'=>true],['url'=>$destination,'topic'=>'tyres','hub'=>false,'links'=>[]]];
foreach([false,true] as $bad){
 $doc=new DOMDocument();
 $doc->loadHTML('<html><body><nav><ol><li>Shop</li><li>'.($bad?'Contact':'Parts').'</li></ol></nav><main><h2>'
  .($bad?'Other':'Equipment').'</h2><p>Select wheels for your vehicle.</p></main></body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
 $seen=$bad?[]:[$destination=>true];
 $found=[];
 $emit=static function($id,$issue,$evidence)use(&$found){$found[$id]=[$issue,$evidence];};
 AIVisiory\Seo\TopicMap::analyze($address,$map,$seen,$emit);
 AIVisiory\Seo\PageBrief::analyze(new DOMXPath($doc),$address,$brief,$seen,0,$emit);
 foreach(['E02'=>'unreachable_pages','E05'=>'missing_hub_links','E11'=>'missing_landings','E15'=>'candidate_links','B25'=>'missing_sections','E13'=>'first_difference'] as $id=>$field){
  if($found[$id][0]!==$bad||$found[$id][1][$field]!==($id==='E13'?($bad?2:null):(int)$bad))throw new RuntimeException($id);
  $ids[$id]=true;
 }
}
// Product markup, contact and order controls. No forms are submitted.
foreach([false,true] as $bad){
 $shipping=['shippingDestination'=>['addressCountry'=>'UA'],'shippingRate'=>['currency'=>$bad?'EUR':'USD','value'=>5]];
 $graph=[
  ['@type'=>'Product','name'=>'Disc','offers'=>['@type'=>'Offer','priceCurrency'=>'USD','price'=>20,'shippingDetails'=>[$shipping]]],
  ['@type'=>'ItemList','itemListElement'=>[['@type'=>'ListItem','position'=>1,'item'=>$destination]]],
  ['@type'=>'Organization','name'=>'Workshop','email'=>'sales@example.org']
 ];
 $title=$bad?'Products':'Wheels';
 $forms='';
 foreach(['join','order','contact'] as $form)
  $forms.='<form id="'.$form.'"><input type="email" name="email"><button'.($bad?' disabled':'').'>Send</button></form>';
 $html='<html><head><title>'.$title.'</title><link rel="canonical" href="'.($bad?$destination:$address).'"><script type="application/ld+json">'
  .json_encode(['@context'=>'https://schema.org','@graph'=>$graph],JSON_THROW_ON_ERROR).'</script></head><body><main><h1>'.$title.'</h1>Workshop '
  .($bad?'':'sales@example.org').$forms.($bad?'<nav><a href="/wheels">Unrelated</a><a href="/other">Other</a></nav>':'<p><a href="/wheels">Wheels for cars</a></p>').'</main></body></html>';
 $data=['html'=>$html,'schema_review'=>['store'=>true,'category'=>'Wheels','facet_canonical'=>$address,'registration'=>'join','quote'=>'order','lead'=>'contact']];
 $result=AIVisiory\ServiceWorkbench\Executor::run('schema',$data,7,'en',['url'=>$address]);
 $evidence=$result['detail']['schema_factor_observations'];
 foreach(['M08','M09','M12','M13','M14','M15','M17'] as $id){
  $entry=$evidence[$id];
  if($entry['status']!==($bad?'NEEDS_REVIEW':'OBSERVED')||$entry['evidence']['review_errors']!==(int)$bad||empty($entry['recommendation']['text']))
   throw new RuntimeException($id.' '.json_encode($entry['evidence']));
  $ids[$id]=true;
 }
 $items=AIVisiory\Seo\PageElements::checks('internal_links',$address,[
  'html'=>$html,'target_titles'=>[['url'=>$destination,'title'=>'Wheels for cars']],'internal_link_limit'=>1
 ],'en');
 $links=array_column($items,null,'code');
 foreach(['E09'=>['review_anchors',0,1],'E14'=>['in_body_paragraphs',1,0],'E16'=>['internal_count',1,2]] as $id=>[$field,$ok,$issue]){
  if($links[$id]['evidence'][$field]!==($bad?$issue:$ok)||$links[$id]['status']!==($bad&&$id!=='E14'?'NEEDS_REVIEW':'OBSERVED'))throw new RuntimeException($id);
  $ids[$id]=true;
 }
}
require_once __DIR__.'/../src/ServiceWorkbench/SustainedDecline.php';
$quality=['recommendations_suppressed'=>false,'declared_contexts'=>['dataset'=>['sampled'=>false]]];
foreach([80,81] as $end){
 $history=[];
 foreach([100,95,90,85,$end] as $i=>$value)$history[]=['date'=>'2026-01-0'.($i+1),'value'=>$value];
 $note=AIVisiory\ServiceWorkbench\SustainedDecline::observe($history,$quality);
 if($end===80?($note['values']??null)!==[100,95,90,85,80]:$note!==null)throw new RuntimeException('P05');
}
$ids['P05']=true;
echo 'PASS '.count($ids).' capture pairs '.implode(',',array_keys($ids))."\n";
