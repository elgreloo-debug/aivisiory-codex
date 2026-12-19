<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(77);
require_once 'src/ServiceWorkbench/Store.php';
use AIVisiory\ServiceWorkbench\Executor;

function resultFor(string $body,string $service='page_seo'):array{
 $r=Executor::run($service,['html'=>"<html><body>$body</body></html>"],7,'en',['url'=>'https://example.org/page']);
 return array_column($r['checks'],null,'code');
}
function expectResult(array $items,string $id,string $state,array $facts):void{
 if(($items[$id]['status']??'')!==$state)throw new RuntimeException("$id status expected $state");
 foreach($facts as $key=>$value)if(($items[$id]['evidence'][$key]??null)!==$value)throw new RuntimeException("$id $key");
}
$variants=[
 ['<img src="x">','<img src="x" alt="Diagram">','images_missing_alt_attribute'],
 ['<a href="/next"></a>','<a href="/next" aria-label="Next"></a>','unnamed_links_or_buttons'],
 ['<input id="a">','<label for="a">City</label><input id="a">','unlabelled_form_controls']
];
for($mask=0;$mask<8;$mask++){
 $body='<button hidden></button>';$facts=[];$issues=0;
 foreach($variants as $pos=>[$bad,$ok,$field]){
  $flag=($mask>>$pos)&1;
  $issues+=$flag;$facts[$field]=$flag;$body.=$flag?$bad:$ok;
 }
 $facts['automated_issue_count']=$issues;
 $r=resultFor($body);
 foreach(['A28','G27','H16','I05'] as $id)expectResult($r,$id,$issues?'NEEDS_REVIEW':'OBSERVED',$facts);
}
echo "PASS 8 independent combinations of alt, action names and labels on A28/G27/H16/I05\n";
$cases=[
 ['<time itemprop="datePublished" datetime="2026-03-05">P</time><time itemprop="dateModified" datetime="2026-03-04">M</time>',1],
 ['<time itemprop="dateModified" datetime="2026-03-04">M</time><time itemprop="dateModified" datetime="2026-03-04">M</time>',0],
 ['<time itemprop="datePublished" datetime="2026-03-05">P</time><time itemprop="datePublished" datetime="2026-03-04">P</time>',1],
 ['<time itemprop="dateModified" datetime="2026-02-28T23:59:60Z">M</time>',1],
];
foreach($cases as [$body,$issues])expectResult(resultFor($body),'G18',$issues?'NEEDS_REVIEW':'OBSERVED',['timeline_issues'=>$issues]);
expectResult(resultFor('<a rel="external nofollow" href="/ads">Shop</a><q cite="/book">Tea</q><a rel="CITE nofollow" href="/ref">Source</a>'),'G16','OBSERVED',['invalid_citations'=>0,'explicit_reference_links'=>1,'citation_markup_count'=>1]);
echo "PASS chronology, duplicate date declarations, malformed seconds and citation tokens\n";
foreach(['This is a complete sentence.','Это одно простое предложение здесь.','Це одне дуже просте речення.'] as $phrase){
 $r=resultFor('<main><p>'.$phrase.'</p><p>Short.</p></main>','content');
 expectResult($r,'I02','OBSERVED',['longest_sentence_words'=>5,'sentences_with_4plus_words'=>1]);
 expectResult($r,'B10','OBSERVED',['visible_word_count_estimate'=>6]);
}
foreach(['<h2>Tea</h2>','<h1>Tea</h1><h2></h2>','<h1>Tea</h1><h4>Cups</h4>'] as $body)
 expectResult(resultFor($body,'content'),'I03','NEEDS_REVIEW',[]);
$r=resultFor('<div role="navigation"><a href=""></a><a href="/page"></a><a href="/ok">OK</a><a hidden href="#"></a></div><a href="#">Other</a>','content');
expectResult($r,'I04','NEEDS_REVIEW',['nav_targets'=>3,'nav_faults'=>2]);
echo "PASS English, Russian and Ukrainian sentence samples, three hierarchy defects and navigation-only targets\n";
