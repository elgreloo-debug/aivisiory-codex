<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/HtmlSignals.php';
require_once __DIR__.'/../src/Seo/FactorEvidence.php';
require_once __DIR__.'/../src/Seo/CanonicalFactorCatalog.php';
use AIVisiory\Seo\{HtmlSignals,FactorEvidence,CanonicalFactorCatalog,StructuredDataDiagnostics};
$out=getenv('AIVISIORY_COMMERCE_FACTOR_OUT')?:null;if($out!==null){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..'))throw new RuntimeException('INVALID_OUTPUT');$out=dirname(__DIR__).'/'.$out;if(is_file($out.'/receipt.json'))throw new RuntimeException('REFUSE_FINALIZED_SNAPSHOT');if(!is_dir($out.'/pdf'))mkdir($out.'/pdf',0775,true);}

$f=json_decode(file_get_contents(__DIR__.'/fixtures/commerce_factors_20261104/cases.json'),true,512,JSON_THROW_ON_ERROR);
$n=0;$fail=[];
function commerceCheck(bool $ok,string $name):void{global $n,$fail;$n++;if(!$ok)$fail[]=$name;}
function commerceHtml(array $nodes):string{return '<!doctype html><html lang="uk"><head><title>Товар North</title><script type="application/ld+json">'.json_encode(['@context'=>'https://schema.org','@graph'=>$nodes],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG).'</script></head><body><h1>Товар North</h1></body></html>';}
function commerceReport(string $html,string $url):array{return CanonicalFactorCatalog::report(CanonicalFactorCatalog::load(__DIR__.'/../config/factors.json'),FactorEvidence::fromSignals(HtmlSignals::inspect($html,$url)))['factors'];}
$html=commerceHtml($f['graph']);$actual=commerceReport($html,$f['url']);$missing=commerceReport('<html><body><h1>No declarations</h1></body></html>',$f['url']);
$invalid=commerceReport('<html><head><script type="application/ld+json">{</script></head></html>',$f['url']);
foreach($f['expected'] as $id=>$expected){
 commerceCheck($actual[$id]['status']===$expected['status'],$id.' positive status');
 foreach($expected['evidence'] as $key=>$value)commerceCheck(($actual[$id]['evidence'][$key]??null)===$value,$id.' independent '.$key);
 commerceCheck($missing[$id]['status']==='NOT_MEASURED',$id.' absent is unknown');
 commerceCheck($id==='G30'?$invalid[$id]['status']==='NEEDS_REVIEW':$invalid[$id]['status']==='NOT_MEASURED',$id.' invalid JSON');
 commerceCheck($actual[$id]['source']==='HTML_ONLY'&&$actual[$id]['certified']===false&&$actual[$id]['limitation']!=='',$id.' scoped source');
 commerceCheck($actual[$id]['recommendation']['business_impact']['revenue']===null,$id.' no invented revenue');
}
// Missing optional fields must lead to applicability review, not a false optional-field defect.
$bare=commerceReport(commerceHtml([['@type'=>'Product'],['@type'=>'ProductGroup'],['@type'=>'Offer'],['@type'=>'LocalBusiness']]),$f['url']);
foreach(['M03','M07','M10','M16','M19','N04','N12'] as $id){commerceCheck($bare[$id]['status']==='NOT_MEASURED',$id.' optional absence');commerceCheck($bare[$id]['recommendation']['type']==='REVIEW_APPLICABILITY',$id.' applicability prompt');}
foreach(['M01','M02','M05','M06','M18','N05'] as $id)commerceCheck($bare[$id]['status']==='NEEDS_REVIEW',$id.' incomplete entity');
// One node carrying repeated/aliased types is still one entity of each normalized type.
$duplicate=StructuredDataDiagnostics::inspect([json_encode(['@context'=>'https://schema.org','@type'=>['Product','Product','https://schema.org/Product'],'name'=>'N'])]);
commerceCheck($duplicate['entities']===1&&$duplicate['entity_counts_by_type']['Product']===1,'duplicate normalized types counted once');
commerceCheck($duplicate['property_presence_by_type']['Product']['name']===1,'duplicate normalized properties counted once');
$empty=commerceReport(commerceHtml([['@type'=>'Product','name'=>' ','description'=>null,'image'=>[],'sku'=>'','review'=>null],['@type'=>'Offer','price'=>0,'priceCurrency'=>'','availability'=>null]]),$f['url']);
commerceCheck($empty['M01']['status']==='NEEDS_REVIEW'&&$empty['M02']['status']==='NEEDS_REVIEW'&&$empty['M06']['status']==='NEEDS_REVIEW','null/empty values not supplied');
commerceCheck($empty['M05']['evidence']['price_declarations']===1&&$empty['M05']['evidence']['currency_declarations']===0,'zero price distinct from absent currency');
$foreign=commerceReport(commerceHtml([['@type'=>'https://untrusted.example/Product','name'=>'Other']]),$f['url']);commerceCheck($foreign['L03']['status']==='NOT_MEASURED'&&$foreign['M01']['status']==='NOT_MEASURED','foreign namespace not Schema Product');
$again=commerceReport($html,$f['url']);commerceCheck($actual===$again,'deterministic reanalysis');
// Explicit resource boundaries of the local JSON-LD extractor.
commerceCheck(StructuredDataDiagnostics::inspect(array_fill(0,100,'{"@type":"Product","@context":"https://schema.org"}'))['entities']===100,'100 blocks accepted');
try{StructuredDataDiagnostics::inspect(array_fill(0,101,'{}'));commerceCheck(false,'101 blocks rejected');}catch(InvalidArgumentException $e){commerceCheck($e->getMessage()==='TOO_MANY_JSONLD_BLOCKS','101 blocks rejected');}
commerceCheck(StructuredDataDiagnostics::inspect(['{}'.str_repeat(' ',262142)])['valid_json']===1,'262144 bytes accepted');
try{StructuredDataDiagnostics::inspect(['{}'.str_repeat(' ',262143)]);commerceCheck(false,'262145 bytes rejected');}catch(InvalidArgumentException $e){commerceCheck($e->getMessage()==='JSONLD_BLOCK_TOO_LARGE','262145 bytes rejected');}
$result=['status'=>$fail?'FAIL':'PASS','assertions'=>$n,'failures'=>$fail,'factor_ids'=>array_keys($f['expected']),'fully_accepted'=>false,'scope'=>$f['contract']];
if($out!==null)file_put_contents($out.'/oracles.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n");echo json_encode($result,JSON_UNESCAPED_UNICODE)."\n";exit($fail?1:0);
