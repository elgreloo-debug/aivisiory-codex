<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
require_once __DIR__.'/../src/Seo/FactorPresentation.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,Csv};
use AIVisiory\Seo\FactorPresentation;
$f=json_decode(file_get_contents(__DIR__.'/fixtures/commerce_factors_20261104/cases.json'),true,512,JSON_THROW_ON_ERROR);
function chainHtml(array $nodes):string{return '<html lang="uk"><head><title>North</title><meta name="description" content="Supplied product declarations"><script type="application/ld+json">'.json_encode(['@context'=>'https://schema.org','@graph'=>$nodes],JSON_HEX_TAG|JSON_UNESCAPED_UNICODE).'</script></head><body><h1>Товар North</h1></body></html>';}
$cases=['full'=>chainHtml($f['graph']),'optional'=>chainHtml([['@type'=>'Product'],['@type'=>'ProductGroup'],['@type'=>'Offer'],['@type'=>'LocalBusiness']]),'invalid'=>'<html><head><script type="application/ld+json">{</script></head><body><h1>North</h1></body></html>'];
$n=0;$fixtures=[];$out=__DIR__.'/../verification/commerce-factors-2026-11-04';if(!is_dir($out.'/pdf'))mkdir($out.'/pdf',0775,true);
function chainCheck(bool $ok,string $name):void{global $n;$n++;if(!$ok)throw new RuntimeException($name);}
foreach($cases as $name=>$html){$expected=[];
 foreach(['en','ru','uk'] as $lang){
  $r=Executor::run('schema',['url'=>$f['url'],'html'=>$html],71,$lang);
  chainCheck(count($r['detail']['schema_factor_observations'])===34,'34 schema observations');
  chainCheck($r['detail']['schema_input_sha256']===hash('sha256',$html),'original source hash');
  $saved=['id'=>123,'created_at'=>'2026-11-04 12:00:00','result'=>$r];$before=json_encode($saved);$rendered=View::render($saved,$lang);$csv=Csv::render($r);
  $dictionary=FactorPresentation::dictionary($lang)['html_schema'];
  foreach($f['expected'] as $id=>$oracle){$rows=array_values(array_filter($r['checks'],static fn($c)=>($c['code']??null)===$id));chainCheck(count($rows)===1,$id.' unique report check');$row=$rows[0];$factor=$r['detail']['schema_factor_observations'][$id];
   chainCheck($row['evidence']===$factor['evidence']&&$row['status']===$factor['status'],$id.' evidence chain');
   if($name==='full'){foreach($oracle['evidence'] as $key=>$value){chainCheck(($row['evidence'][$key]??null)===$value,$id.' expected retained '.$key);$expected['detail.schema_factor_observations.'.$id.'.evidence.'.$key]=$value;}}
   chainCheck(str_contains($rendered,htmlspecialchars($dictionary['limitations'][$id],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),$id.' localized limit');
   chainCheck(str_contains($csv,'schema_factor_observations.'.$id.'.evidence'),$id.' full CSV evidence');
   if($name==='optional'&&in_array($id,['M03','M07','M10','M16','M19','N04','N12'],true))chainCheck(str_contains($rendered,htmlspecialchars($dictionary['recommendations']['REVIEW_APPLICABILITY'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),$id.' localized applicability');
  }
  file_put_contents($out.'/pdf/'.$name.'-'.$lang.'.pdf',Pdf::render($saved,$lang));file_put_contents($out.'/'.$name.'-'.$lang.'.json',json_encode($saved,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
  chainCheck(json_encode($saved)===$before,'render immutability');
  $again=Executor::run('schema',['url'=>$f['url'],'html'=>$html],71,$lang);chainCheck($again['detail']===$r['detail'],'comparable reanalysis');
 }
 $fixtures[$name]=['service'=>'schema','input'=>['url'=>$f['url'],'html'=>$html],'expected'=>$expected,'factor_ids'=>array_keys($f['expected'])];
}
file_put_contents($out.'/browser-fixtures.json',json_encode(['cases'=>$fixtures],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
file_put_contents($out.'/chain.json',json_encode(['status'=>'PASS','assertions'=>$n,'cases'=>3,'locales'=>['en','ru','uk'],'pdfs'=>9,'scope'=>'Supplied HTML declaration chain only; no full factor/service acceptance'],JSON_PRETTY_PRINT)."\n");echo "PASS $n schema chain assertions\n";
