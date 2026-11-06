<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/HtmlSignals.php';require_once __DIR__.'/../src/Seo/FactorEvidence.php';require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\{HtmlSignals,FactorEvidence,CanonicalFactorCatalog};
$f=json_decode(file_get_contents(__DIR__.'/fixtures/declarations_20261106/cases.json'),true,32,JSON_THROW_ON_ERROR);$n=0;
function dc(bool $v,string $label):void{global $n;$n++;if(!$v)throw new RuntimeException($label);}
foreach($f['cases'] as $case){$html='<html><head>'.$case['head'].'</head><body><h1>Fixture</h1></body></html>';$signals=HtmlSignals::inspect($html,$f['url']);$raw=FactorEvidence::fromSignals($signals);$r=CanonicalFactorCatalog::report(CanonicalFactorCatalog::load(__DIR__.'/../config/factors.json'),$raw);
 foreach(['A31','A35'] as $id){$item=$r['factors'][$id];foreach($case[$id] as $key=>$expected)dc(($key==='status'?$item[$key]:($item['evidence'][$key]??null))===$expected,$case['name'].' '.$id.' '.$key);dc($item['source']==='HTML_ONLY',$id.' source');dc($item['recommendation']['business_impact']['revenue']===null,$id.' no financial guess');if($item['status']==='NEEDS_REVIEW')dc($item['recommendation']['type']==='EVIDENCE_BASED_REVIEW',$id.' triggered recommendation');}
}
$missing=FactorEvidence::fromSignals(['source'=>'HTML_ONLY']);foreach(['A31','A35'] as $id)dc($missing['factors'][$id]['status']==='NOT_MEASURED','missing extractor data cannot establish an observation');
foreach(['<meta name="robots" content="index">','<link rel="canonical" href="/a">'] as $tag){try{HtmlSignals::inspect('<html><head>'.str_repeat($tag,101).'</head><body></body></html>',$f['url']);throw new LogicException('limit bypass');}catch(InvalidArgumentException $e){dc($e->getMessage()==='DECLARATION_LIMIT','declaration limit');}}
$changed=HtmlSignals::inspect('<html><head><link rel="canonical" href="relative"></head></html>',$f['url'],null,'https://else.example/new/base');dc($changed['declaration_factor_evidence']['A31']['evidence']['resolved_targets']===['https://else.example/new/relative'],'effective document URL used');
echo json_encode(['status'=>'PASS','assertions'=>$n,'cases'=>count($f['cases']),'scope'=>'Independent supplied-HTML declaration expectations and counterexamples; no live or indexing claims.']).PHP_EOL;
