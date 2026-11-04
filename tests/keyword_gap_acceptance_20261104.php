<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
$n=0;$cases=[];$period=['start'=>'2026-10-01','end'=>'2026-10-31'];$url='https://example.org/a';
function kgCheck(bool $value,string $name):void{global $n;if(!$value)throw new RuntimeException($name);$n++;}
function kgReject(string $service,array $input,string $error):void{global $url;try{Executor::run($service,$input,8,'en',['url'=>$url]);throw new LogicException('INVALID_ACCEPTED');}catch(InvalidArgumentException $e){kgCheck($e->getMessage()===$error,$service.' expected '.$error.' got '.$e->getMessage());}}
// Manual graph oracle: A-B and B-C have Jaccard 2/3, A-C only 1/3.
// Connected components must retain A/B/C together and unrelated D separately.
$words=[['keyword'=>'red shoe','volume'=>0],['keyword'=>'red shoe sale'],['keyword'=>'shoe sale'],['keyword'=>'blue hat','volume'=>100,'difficulty'=>50,'intent'=>'commercial']];
foreach(['keyword_research','keyword_recommendations'] as $service){
 foreach(['en','ru','uk'] as $lang){
  $r=Executor::run($service,$period+['rows'=>$words],8,$lang);
  kgCheck($r['metrics']===['keywords'=>4,'clusters'=>2],$service.' lexical components');
  $mapped=array_column($r['detail']['keywords'],null,'keyword');kgCheck($mapped['red shoe']['cluster']===$mapped['shoe sale']['cluster']&&$mapped['red shoe']['cluster']!==$mapped['blue hat']['cluster'],$service.' transitive candidate graph');
  kgCheck($mapped['red shoe']['volume']===0&&$mapped['shoe sale']['volume']===null,$service.' zero versus unknown');
  kgCheck($mapped['red shoe sale']['intent']==='unknown',$service.' intent not invented');
  kgCheck($r['input_provenance']['independently_verified']===false,$service.' unverified');
  $saved=['id'=>617,'created_at'=>'2026-11-04 12:00:00','result'=>$r];kgCheck(str_contains(View::render($saved,$lang),'2026-10-01 - 2026-10-31'),$service.' HTML period');file_put_contents(__DIR__.'/../verification/keyword-gap-acceptance-2026-11-04/pdf/'.$service.'-'.$lang.'.pdf',Pdf::render($saved,$lang));
 }
 $again=Executor::run($service,$period+['rows'=>array_reverse($words)],8);kgCheck($again['detail']['clusters']===$r['detail']['clusters'],$service.' stable lexical ordering');
 $empty=Executor::run($service,$period+['rows'=>[]],8);kgCheck($empty['status']==='NEEDS_DATA'&&$empty['metrics']===['keywords'=>null,'clusters'=>null],$service.' empty not zero');
 foreach([[['keyword'=>"Red\u{00A0}shoe"],['keyword'=>' red shoe ']], [['keyword'=>'x','intent'=>'invented']], [['keyword'=>'x','volume'=>1.5]], [['keyword'=>'x','difficulty'=>101]], [['keyword'=>"\u{00A0}"]]] as $i=>$rows)kgReject($service,$period+['rows'=>$rows],['DUPLICATE_KEYWORD','INVALID_INTENT','INVALID_INTEGER','INVALID_METRIC','INVALID_TEXT'][$i]);
 $rows=[];for($i=0;$i<300;$i++)$rows[]=['keyword'=>'word'.$i];kgCheck(Executor::run($service,$period+['rows'=>$rows],8)['metrics']['keywords']===300,$service.' 300 rows');$rows[]=['keyword'=>'overflow'];kgReject($service,$period+['rows'=>$rows],'INVALID_ROWS');$cases[$service]='PASS';
}
$pages=[['url'=>$url,'keywords'=>['red shoe']],['url'=>'https://competitor.example/a','keywords'=>['red shoe','hiking','hiking','Boots']],['url'=>'https://competitor.example/b','keywords'=>['hiking','packs']]];
foreach(['competitor_analysis','content_gaps'] as $service){
 foreach(['en','ru','uk'] as $lang){$r=Executor::run($service,$period+['pages'=>$pages],8,$lang,['url'=>$url]);kgCheck($r['metrics']===['pages'=>3,'competitor_pages'=>2,'missing_terms'=>3],$service.' set difference');$e=$r['detail']['gap_evidence'];kgCheck(array_column($e,'keyword')===['hiking','boots','packs'],$service.' evidence ranking');kgCheck(array_column($e,'competitor_pages')===[2,1,1],$service.' duplicates do not add votes');kgCheck(array_column($e,'competitor_coverage_percent')===[100.0,50.0,50.0],$service.' independent page shares');kgCheck(count($r['recommendations'])===1,$service.' evidence-linked recommendation');$saved=['id'=>618,'created_at'=>'2026-11-04 12:00:00','result'=>$r];kgCheck(str_contains(View::render($saved,$lang),'2026-10-01 - 2026-10-31'),$service.' HTML period');file_put_contents(__DIR__.'/../verification/keyword-gap-acceptance-2026-11-04/pdf/'.$service.'-'.$lang.'.pdf',Pdf::render($saved,$lang));}
 $again=Executor::run($service,$period+['pages'=>$pages],8,'en',['url'=>$url]);kgCheck($again['detail']['gap_evidence']===$r['detail']['gap_evidence'],$service.' repeat');
 kgReject($service,$period+['pages'=>[$pages[0]]],'OWN_AND_COMPETITOR_EVIDENCE_REQUIRED');kgReject($service,$period+['pages'=>[$pages[1],$pages[2]]],'OWN_AND_COMPETITOR_EVIDENCE_REQUIRED');kgReject($service,$period+['pages'=>[$pages[0],$pages[1],$pages[1]]],'DUPLICATE_COMPETITOR');
 $blank=$pages;foreach($blank as &$page)$page['keywords']=[];unset($page);$empty=Executor::run($service,$period+['pages'=>$blank],8,'en',['url'=>$url]);kgCheck($empty['metrics']['missing_terms']===0&&$empty['recommendations']===[],$service.' measured empty keyword sets');
 $limit=[$pages[0]];for($i=0;$i<24;$i++)$limit[]=['url'=>'https://competitor.example/p'.$i,'keywords'=>[]];kgCheck(Executor::run($service,$period+['pages'=>$limit],8,'en',['url'=>$url])['metrics']['pages']===25,$service.' 25 pages');$limit[]=['url'=>'https://competitor.example/overflow','keywords'=>[]];kgReject($service,$period+['pages'=>$limit],'INVALID_ROWS');
 $tooMany=$pages;$tooMany[0]['keywords']=array_fill(0,501,'x');kgReject($service,$period+['pages'=>$tooMany],'INVALID_KEYWORDS');$cases[$service]='PASS';
}
file_put_contents(__DIR__.'/../verification/keyword-gap-acceptance-2026-11-04/targeted.json',json_encode(['status'=>'PASS','assertions'=>$n,'services'=>$cases,'fully_accepted'=>false,'scope'=>'Independent lexical set/graph boundary expectations only; no search volume or search intent verification'],JSON_PRETTY_PRINT));echo "PASS $n keyword/gap assertions\n";
