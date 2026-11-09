<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';require_once __DIR__.'/support/P2ServiceFixture_20261109.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,LinkResponses,ReportComparison,Store};
use AIVisiory\Seo\LinkResponseFactorEvidence;
$f=json_decode(file_get_contents(__DIR__.'/fixtures/link_response_factors_20261109.json'),true,64,JSON_THROW_ON_ERROR);$n=0;$artifacts=[];
function linkFactorCheck(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException($name);$n++;}
$out=getenv('AIVISIORY_LINK_FACTOR_OUT');
if($out){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..'))throw new RuntimeException('INVALID_OUTPUT');$out=dirname(__DIR__).'/'.$out;for($dir=$out;$dir!==dirname(__DIR__);$dir=dirname($dir))if(is_link($dir)||is_file($dir.'/receipt.json'))throw new RuntimeException('REFUSE_SEALED_OUTPUT');if(file_exists($out.'/unit.json'))throw new RuntimeException('NEW_PROOF_REQUIRED');if(!is_dir($out))mkdir($out,0775,true);}
$dbFixture=null;if(getenv('AIVISIORY_DISPOSABLE_DB')==='YES'){$base=json_decode(file_get_contents(__DIR__.'/fixtures/semantic_acceptance_20261103/services.json'),true,64,JSON_THROW_ON_ERROR);$dbFixture=new P2ServiceFixture(['service_id'=>'broken_links'],['id'=>'html'],$f['cases']['broken_links/html'],$base);}
try{
foreach($f['factor_cases'] as $name=>$case){
 $r=Executor::run('broken_links',$case['input'],7,'en',['url'=>$f['url']]);$factors=$r['detail']['link_response_factor_observations'];
 linkFactorCheck(array_keys($factors)===['A21','E08'],'only independently supported factors');
 foreach($case['expected'] as $id=>$want){$factor=$factors[$id];linkFactorCheck($factor['status']===$want['status'],$name.' '.$id.' status');
  foreach($want as $key=>$expected)if($key!=='status')linkFactorCheck($factor['evidence'][$key]===$expected,$name.' '.$id.' '.$key);
  linkFactorCheck($factor['source']==='USER_IMPORTED_DATA'&&!$factor['certified']&&!$factor['evidence']['independently_verified']&&!$factor['evidence']['sitewide_conclusion'],'no acceptance/source promotion');
  linkFactorCheck($factor['evidence']['measurement_version']===LinkResponseFactorEvidence::VERSION,'isolated factor method');
  if($want['status']==='NEEDS_REVIEW')linkFactorCheck($factor['recommendation']['trigger']['field']==='not_found_observations'&&$factor['recommendation']['trigger']['count']===$want['not_found_observations'],'factor-specific actionable evidence');
 }
 foreach($r['recommendations'] as $rec)if(($rec['evidence']['rule']??null)==='BROKEN_LINK_TARGET'){
  $internal=$rec['evidence']['observations']['internal'];linkFactorCheck($rec['factor']===($internal?['A21','E08']:['A21']),'recommendation scopes internal/external factors');
 }
 linkFactorCheck($r['version']===LinkResponses::VERSION&&strlen($r['version'])<=40,'storage-safe method version');
 if(in_array($name,['mixed','internal_repaired'],true))foreach(['en','ru','uk'] as $lang){
  $r=Executor::run('broken_links',$case['input'],7,$lang,['url'=>$f['url']]);$saved=['id'=>1,'created_at'=>'2026-11-09 00:00:00','result'=>$r];
  if($dbFixture){$df=$dbFixture;$id=Store::save($df->db,$df->tenant,$df->user,$df->projects[0],'broken_links',$case['input'],bin2hex(random_bytes(16)),$lang,$df->urlId)['report_id'];$saved=Store::get($df->db,$df->tenant,$df->user,$df->projects[0],$id);foreach($case['expected'] as $fid=>$want)linkFactorCheck($saved['result']['detail']['link_response_factor_observations'][$fid]['status']===$want['status'],'actual Store factor state');}
  $prior=serialize($saved);$html=View::render($saved,$lang);$pdf=Pdf::render($saved,$lang);$text=PdfUnicodeText::extract($pdf);$words=json_decode(file_get_contents(__DIR__.'/../config/link_response_factor_display_20261109.json'),true,32,JSON_THROW_ON_ERROR)[$lang];
  foreach($case['expected'] as $id=>$want){linkFactorCheck(str_contains($html,htmlspecialchars($words[$want['status']],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),'localized HTML factor recommendation');linkFactorCheck(str_contains($text,$words[$want['status']]),'localized PDF factor recommendation');}
  linkFactorCheck(str_contains($html,htmlspecialchars($words['limitation'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'))&&str_contains($text,$words['limitation']),'scope limitation reaches HTML/PDF');linkFactorCheck(serialize($saved)===$prior,'presentation immutable');
  if($out){$stem=$name.'-'.$lang;file_put_contents($out.'/'.$stem.'.html',$html);file_put_contents($out.'/'.$stem.'.pdf',$pdf);$artifacts[]=['pdf'=>$stem.'.pdf','locale'=>$lang,'case'=>$name];}
 }
}
$r=Executor::run('broken_links',$f['factor_cases']['mixed']['input'],7,'en',['url'=>$f['url']]);$old=$r;$old['version']='service-workbench-20261105-links';linkFactorCheck(ReportComparison::compare($old,$r)['reason']==='IDENTITY_MISMATCH','old andfactor-enriched link methods not silently mixed');
$words=json_decode(file_get_contents(__DIR__.'/../config/link_response_factor_display_20261109.json'),true,32,JSON_THROW_ON_ERROR);foreach(['ru','uk'] as $lang){linkFactorCheck(array_keys($words['en'])===array_keys($words[$lang]),'translation keys complete');foreach($words[$lang] as $value)linkFactorCheck(trim($value)!=='','nonempty translation');}
}finally{if($dbFixture)$dbFixture->cleanup();}
if($out)file_put_contents($out.'/unit.json',json_encode(['status'=>'PASS','assertions'=>$n,'bounded_factor_ids'=>['A21','E08'],'actual_store_chain'=>$dbFixture!==null,'scope'=>'Independent supplied-capture counts/states,internal/external recommendation binding,localized HTML/PDF andmethod isolation;not live/source/human acceptance','artifacts'=>$artifacts],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL);
echo "PASS $n A21/E08 supplied-capture factor assertions\n";
