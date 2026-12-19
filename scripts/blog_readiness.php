<?php
declare(strict_types=1);
use AIVisiory\Blog\BlogDraftImporter;
require_once __DIR__.'/../src/BlogDraftImporter.php';
if(PHP_SAPI!=='cli')exit(77);
// Plan positions refer to §15. Existing overlapping subjects require editorial confirmation.
$plan=[
 1=>'seo-page-audit',2=>'technical-seo-errors',3=>'content-search-intent',
 4=>'seo-audit-checklist',5=>'seo-audit-tool-cost',6=>'keyword-optimization',
 7=>'content-gap-analysis',8=>'keyword-cannibalization',9=>'internal-linking-strategy',
 10=>'ai-seo-tool-limits',11=>'search-console-ctr',12=>'measure-seo-impact',
];
$rows=[];
foreach(['seed_18_drafts','topic_drafts'] as $name){
 $file=__DIR__.'/../content/blog/'.$name.'.json';
 $rows=array_merge($rows,json_decode(file_get_contents($file),true,64,JSON_THROW_ON_ERROR));
}
$outsideExercises=[];
$seen=$links=$groups=$short=$missing=[];
foreach(BlogDraftImporter::normalize($rows) as $a){
 $group=$a['translation_group'];
 $lang=$a['locale'];
 $key="$group/$lang";
 $doc=new DOMDocument();
 $doc->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$a['body_html'].'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
 $xpath=new DOMXPath($doc);
 foreach($xpath->query('//script|//style|//template|//*[@hidden]') as $node)$node->parentNode->removeChild($node);
 $plain=preg_replace('/[\s\p{Z}]+/u','',$doc->getElementsByTagName('body')->item(0)->textContent);
 foreach(['title'=>$a['title'],'body'=>$plain] as $type=>$text){
  $hash=$type.':'.hash('sha256',mb_strtolower(trim($text)));
  if(isset($seen[$hash]))throw new RuntimeException("$key duplicate $type with ".$seen[$hash]);
  $seen[$hash]=$key;
 }
 foreach(['//h2[normalize-space()]','//h3[normalize-space()]','//a[contains(concat(" ",normalize-space(@class)," ")," article-cta-primary ")][@href][normalize-space()]'] as $query)
  if(!$xpath->query($query)->length)throw new RuntimeException("$key missing $query");
 $prefix='/'.($lang==='uk'?'ua':$lang).'/';
 $paths=[];
 foreach($xpath->query('//a[@href]') as $link){
  $url=$link->getAttribute('href');
  if(str_starts_with($url,'#')){
   if(!$doc->getElementById(substr($url,1)))throw new RuntimeException("$key broken fragment $url");
   continue;
  }
  if(!str_starts_with($url,$prefix)||!preg_match('~^/[a-z0-9/-]+$~D',$url))throw new RuntimeException("$key invalid link $url");
  $paths[$url]=$links[$url]=true;
 }
 if(count($paths)<2)throw new RuntimeException("$key internal links");
 if($group==='seo-audit-checklist'&&$xpath->query('//ol/li[normalize-space()]')->length!==50)throw new RuntimeException("$key expected 50 checks");
 // Secondary measurement only. Workbook rows can dominate the technical count.
 foreach(iterator_to_array($xpath->query("//details|//table")) as $panel)$panel->parentNode->removeChild($panel);
 $outsideExercises[$group][$lang]=mb_strlen(preg_replace("/[\\s\\p{Z}]+/u","",$doc->getElementsByTagName("body")->item(0)->textContent));
 $length=mb_strlen($plain);
 $groups[$group][$lang]=$length;
 if($length<10000)$short[$key]=10000-$length;
}
foreach($plan as $id=>$group){
 foreach(['en','ru','uk'] as $lang)if(!isset($groups[$group][$lang]))$missing[]="$id/$group/$lang";
}
if(in_array('--http',$argv,true)){
 foreach(array_keys($links) as $path){
  $context=stream_context_create(['http'=>['timeout'=>6,'follow_location'=>0]]);
  $html=file_get_contents('http://127.0.0.1:8123/aivisiory'.$path,false,$context);
  if(!$html||!preg_match('~^HTTP/\S+ 200 ~',$http_response_header[0]??'')||!str_contains($html,'<h1'))throw new RuntimeException("HTTP $path");
 }
}
if($missing)throw new RuntimeException('Missing candidates: '.implode(',',$missing));
echo json_encode(['rows'=>count($rows),'internal_paths'=>count($links),'characters'=>$groups,'characters_outside_details_tables'=>$outsideExercises,'characters_needed'=>$short,'missing_candidates'=>$missing,'editorial_review'=>'required'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\n";
if(in_array('--strict',$argv,true)&&($short||$missing))exit(1);
