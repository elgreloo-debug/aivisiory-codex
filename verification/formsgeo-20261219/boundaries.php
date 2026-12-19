<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once 'src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\{Executor,ServiceInputProtocol};
function verifyMarkup(string $html,array $expected,string $brand=''):void{
 $url='https://example.org/page';
 $data=['url'=>$url,'html'=>'<html>'.$html.'</html>'];
 if($brand!=='')$data['brand_reference']=$brand;
 $report=Executor::run('page_seo',ServiceInputProtocol::normalize('page_seo',$data),7,'ru',['url'=>$url]);
 $items=array_column($report['checks'],null,'code');
 foreach($expected as $id=>[$status,$key,$value]){
  $item=$items[$id];
  if($item['status']!==$status||($item['evidence'][$key]??null)!==$value)throw new RuntimeException("$id $key ".json_encode($item['evidence']));
  echo "PASS $id $status $key=$value\n";
 }
}
verifyMarkup('<head><title>Чай</title><meta property="og:title" content="Чайник"><meta name="twitter:title" content="Дом | Чай"></head><body><h1>Дом</h1><h2> </h2></body>',[
 'G14'=>['NEEDS_REVIEW','empty_headings',1],'G15'=>['NEEDS_REVIEW','matching_title_declarations',2]],'Чай');
verifyMarkup('<script type="application/ld+json">{"@graph":[{"@type":"Organization","name":"Shop"},{"@type":"Product"}]}</script>',[
 'G09'=>['NEEDS_REVIEW','declared_unnamed_entities',1]]);
verifyMarkup('<script type="application/ld+json">{</script><form><input type="email" aria-label="Email"></form>',[
 'G09'=>['NOT_MEASURED','declared_typed_entities',0],'H18'=>['NEEDS_REVIEW','lead_issues',1]]);
verifyMarkup('<form><label id="q">Find</label><input type="search" aria-labelledby="q" required><input type="tel" aria-labelledby="absent"><input type="hidden" name="query"><button aria-disabled="true">Buy</button></form>',[
 'I06'=>['NEEDS_REVIEW','unlabelled_form_controls',1],'I07'=>['OBSERVED','search_control_candidates',1],'H05'=>['OBSERVED','required_unlabelled',0],'H02'=>['NEEDS_REVIEW','inactive_ctas',1]]);
verifyMarkup('<form><input name="email" type="email" aria-label="Email"><input type="tel"></form><form><input type="email" name="address" aria-label="Email"></form>',[
 'H18'=>['NEEDS_REVIEW','lead_issues',1]]);
foreach([0,1] as $missing){
 $body='<form><label>Topic<input name="topic"></label></form><input hidden><input disabled><input type="search"'.($missing?'':' aria-label="Find"').'>';
 $checks=['I06'=>['OBSERVED','form_control_count',1]];
 foreach(['A28','G27','I05','H16'] as $id)$checks[$id]=[$missing?'NEEDS_REVIEW':'OBSERVED','unlabelled_form_controls',$missing];
 verifyMarkup($body,$checks);
}
