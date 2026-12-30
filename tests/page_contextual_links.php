<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/Seo/PageElements.php';
use AIVisiory\Seo\{PageReportPipeline,PageElements,HtmlSignals,FactorEvidence};
$url='https://example.org/docs/index';
foreach([
 ['<main><p><a href="../b">B</a><a href="#top">A</a><a href="mailto:a@example.org">x</a></p><aside><p><a href="/next">next</a></p></aside></main>',2,1],
 ['<base href="https://cdn.example.org/"><article><p><a href="/external">X</a><a href="https://example.org/a">A</a></p></article>',1,1],
 ['<article><p hidden><a href="/1">A</a></p><p inert><a href="/2">B</a></p><p aria-hidden="TRUE"><a href="/3">C</a></p></article>',0,0],
 ['<nav><a href="/a">B</a></nav><main><p><a href="//example.org:8080/a">C</a></p></main>',1,0],
] as [$html,$count,$body]){
 $row=PageReportPipeline::analyze($html,$url)['canonical_factor_report']['factors']['E14'];
 $manual=array_column(PageElements::checks('internal_links',$url,['html'=>$html],'en'),null,'code')['E14'];
 foreach([$row,$manual] as $item){
  if($item['status']!==($count?'OBSERVED':'NOT_MEASURED')||($count&&
   ($item['evidence']['internal_count']!==$count||$item['evidence']['in_body_paragraphs']!==$body)))throw new RuntimeException('E14 mismatch');
 }
}
$signals=HtmlSignals::inspect('<a href="/x">X</a>',$url);
foreach([[],['internal_count'=>1,'in_body_paragraphs'=>2,'unresolved_hrefs'=>0]] as $facts){
 $signals['page_extras']['E14']=$facts;
 if(isset(FactorEvidence::fromSignals($signals)['factors']['E14']))throw new RuntimeException('Invalid placement accepted');
}
echo "PASS contextual links\n";
foreach([
 ['<picture><img alt="АвтоНова-Д"></picture>',0],
 ['<img alt="">',1],
 ['<img hidden alt="Hidden">',1],
 ['<span aria-hidden="true"><img alt="Hidden"></span>',1],
 ['<img alt=" ">Каталог',0],
 ['<span hidden>Text</span>',1],
] as [$content,$expected]){
 $html='<main><a href="/">'.$content.'</a></main>';
 $factors=PageReportPipeline::analyze($html,$url)['canonical_factor_report']['factors'];
 $links=array_column(PageElements::checks('internal_links',$url,['html'=>$html],'ru'),null,'code');
 if($factors['B16']['evidence']['empty_text_anchors']!==$expected||
    $factors['E01']['evidence']['empty_internal_anchors']!==$expected||
    $links['B16']['evidence']['blank_anchors']!==$expected)
  throw new RuntimeException('Inconsistent image anchor evidence');
}
echo "PASS image anchor text\n";
