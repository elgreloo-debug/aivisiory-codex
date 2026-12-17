<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Store.php';
require_once __DIR__.'/../src/Seo/FactorPresentation.php';
use AIVisiory\Seo\{HtmlSignals,FactorEvidence,FactorPresentation};

$counts=[];
function verifySignals(array $signals, array $expected): void {
 global $counts;
 $factors=FactorEvidence::fromSignals(['source'=>'HTML_ONLY']+$signals)['factors'];
 foreach($expected as $id=>$status){
  $item=$factors[$id];
  if($item['status']!==$status)throw new LogicException("$id expected $status got ".$item['status']);
  $counts[$id]=($counts[$id]??0)+1;
  foreach(['en','ru','uk','ua'] as $lang){
   $shown=FactorPresentation::check(['code'=>$id]+$item,$lang);
   if(empty($shown['display_status'])||empty($shown['recommendation'])||$shown['evidence']!==$item['evidence']
    ||($lang!=='en'&&(!preg_match('/\p{Cyrillic}/u',$shown['limitation'])||!preg_match('/\p{Cyrillic}/u',$shown['recommendation']))))
    throw new LogicException("Presentation $lang $id");
  }
 }
}
function markup(string $html,array $expected,string $scheme='https'):void {
 verifySignals(HtmlSignals::inspect($html,$scheme.'://example.invalid/a'),$expected);
}
$o='OBSERVED';$r='NEEDS_REVIEW';$n='NOT_MEASURED';
verifySignals([],array_fill_keys(['A03','A07','A11','A23','N11','B01','B02','B03','B04'],$n));
verifySignals(['on_page'=>['title_count'=>1,'empty_title_count'=>2,'description_count'=>1,'empty_description_count'=>2,'h1_count'=>2,'empty_h1_count'=>3],
 'headings'=>['total'=>1],'content_structure'=>['heading_level_jumps'=>[]],
 'transport_hints'=>['mixed_content_candidates'=>-1],'noindex_meta_detected'=>'false','pagination_links'=>['next'=>'/2']],
 array_fill_keys(['B01','B02','B03','B04','A11','A03','A23'],$n));
verifySignals(['content_structure'=>['heading_level_jumps'=>[['from'=>1,'to'=>2]]],'headings'=>['total'=>2]],['B04'=>$n]);
verifySignals(['pagination_links'=>['prev'=>['']]],['A23'=>$r]);
verifySignals(['canonical_links'=>['https://example.invalid/a'],'international_seo_evidence'=>['issues'=>['INVALID_CANONICAL']]],['A07'=>$r]);
markup('<html lang="uk-UA"><head><title> </title><meta name="description" content=" "></head><body><p>Text</p></body></html>',
 ['B01'=>$r,'B02'=>$r,'B03'=>$r,'B04'=>$n,'A23'=>$o,'N11'=>$o]);
markup('<html lang="bad_tag"><head><title>A</title><title>B</title><meta name="description" content="A"><meta name="description" content="B"><link rel="canonical" href="javascript:void(0)"></head><body><h1>A</h1><h1>B</h1><h2> </h2></body></html>',
 ['B01'=>$r,'B02'=>$r,'B03'=>$o,'B04'=>$r,'N11'=>$r,'A07'=>$n]);
markup('<head><meta name="robots" content="index"><meta name="Googlebot" content="NONE"><link rel="canonical" href="https://example.invalid/a"><link rel="canonical" href="https://example.invalid/b"><link rel="prev" href="/a"><link rel="prev" href="/b"></head>',
 ['A03'=>$r,'A07'=>$r,'A23'=>$r]);
markup('<head><meta name="robots" content="nofollow"></head><body><img src="//example.invalid/p"></body>', ['A03'=>$o,'A11'=>$o]);
markup('<img src="http://example.invalid/p">',['A11'=>$o],'http');
echo json_encode($counts,JSON_THROW_ON_ERROR).PHP_EOL;
