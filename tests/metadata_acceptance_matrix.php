<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\Seo\{HtmlSignals,FactorEvidence,OnPageMetadata,PageAnalyzer,HtmlEvidenceInput,MetadataFactorPresentation as M};
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf};
use AIVisiory\Services\LocalPageAnalyzer;
$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/metadata_acceptance_20261103/cases.json'),true,512,JSON_THROW_ON_ERROR);$checks=0;$ledger=[];$out=getenv('AIVISIORY_METADATA_OUT')?:'';
if($out!==''&&(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..')))throw new RuntimeException('INVALID_OUTPUT');
function metadataCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
foreach($fixture['cases'] as $name=>$case){
 $start=microtime(true);$signals=HtmlSignals::inspect($case['html'],$fixture['url']);$factors=FactorEvidence::fromSignals($signals)['factors'];
 foreach($case['expected'] as $id=>$expected){metadataCheck($factors[$id]['status']===$expected['status'],$name.' '.$id.' status');foreach($expected as $field=>$value)if($field!=='status')metadataCheck(($factors[$id]['evidence'][$field]??null)===$value,$name.' '.$id.'.'.$field);}
 $legacy=LocalPageAnalyzer::run('page_seo',['url'=>$fixture['url'],'html'=>$case['html']]);$page=PageAnalyzer::analyze($case['html'],$fixture['url']);
 foreach(['title'=>'B01','meta_description'=>'B02','h1'=>'B03'] as $code=>$id){$item=array_values(array_filter($page['checks'],fn($c)=>$c['id']===$code))[0];metadataCheck($item['status']===($case['expected'][$id]['status']==='OBSERVED'?'PASS':'ISSUE'),$name.' binary check agrees with canonical presence');}
 foreach(['title','description'] as $field){metadataCheck($legacy['metrics'][$field]===$case[$field],$name.' local '.$field);metadataCheck($page[$field]===$case[$field],$name.' pipeline '.$field);}
 foreach(['metadata','content','page_seo','geo_readiness','fix_verification'] as $service){
  $context=['url'=>$fixture['url']];if($service==='fix_verification')$context['report']=['result'=>Executor::run('page_seo',['html'=>$fixture['base']],11,'en',['url'=>$fixture['url']])];
  foreach(['en','ru','uk'] as $lang){
   $r=Executor::run($service,['html'=>$case['html']],11,$lang,$context);$observations=$r['detail']['metadata_factor_observations'];
   $ids=match($service){'metadata'=>['B01','B02'],'geo_readiness'=>['B03','B04'],default=>['B01','B02','B03','B04']};metadataCheck(array_keys($observations)===$ids,$name.' '.$service.' scope');
   metadataCheck($r['metrics']['checks']===count($r['checks']),$name.' '.$service.' actual check count');
   metadataCheck($r['detail']['metadata_input_sha256']===hash('sha256',$case['html']),$name.' source binding');
   foreach($ids as $id)metadataCheck($observations[$id]['status']===$case['expected'][$id]['status']&&!$observations[$id]['certified'],$name.' '.$service.' '.$id.' persisted meaning');
   $saved=['id'=>321,'created_at'=>'2026-11-03 12:00:00','result'=>$r];$html=View::render($saved,$lang);$dictionary=M::dictionary($lang);
   foreach($ids as $id)metadataCheck(str_contains($html,htmlspecialchars($dictionary['limitations'][$id],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),$name.' '.$service.' localized '.$id);
   metadataCheck(!str_contains($html,'<script>alert(1)</script>'),$name.' escaped evidence');
   if($out!==''&&($service==='metadata'||$service==='content'&&in_array($name,['multiple_meaningful_h1','empty_h2_unicode','skipped_level','no_headings','empty_h1_unicode'],true))){$dir=dirname(__DIR__).'/'.$out.'/metadata-pdf';if(!is_dir($dir))mkdir($dir,0775,true);file_put_contents($dir.'/'.$service.'-'.$name.'-'.$lang.'.pdf',Pdf::render($saved,$lang));}
  }
 }
 $ledger[$name]=['expected'=>$case['expected'],'reason'=>$case['reason'],'elapsed_seconds'=>round(microtime(true)-$start,3),'status'=>'PASS'];
}
foreach([-1,.5,'1',true] as $invalidCount){$bad=HtmlSignals::inspect($fixture['base'],$fixture['url']);$bad['content_structure']['empty_secondary_headings']=$invalidCount;metadataCheck(FactorEvidence::fromSignals($bad)['factors']['B04']['status']==='NOT_MEASURED','invalid empty heading evidence unknown');}
$bad=HtmlSignals::inspect($fixture['base'],$fixture['url']);$bad['content_structure']['empty_secondary_headings']=2;metadataCheck(FactorEvidence::fromSignals($bad)['factors']['B04']['status']==='NOT_MEASURED','H1 plus empty secondary cannot exceed total');
$multiple=Executor::run('content',['html'=>$fixture['cases']['multiple_meaningful_h1']['html']],11,'en',['url'=>$fixture['url']]);$countCheck=array_values(array_filter($multiple['checks'],fn($c)=>$c['code']==='H1_COUNT'))[0];metadataCheck($countCheck['status']==='REVIEW','multiple H1 is explicit review, not automatic SEO error');
$emptyH2=Executor::run('content',['html'=>$fixture['cases']['empty_h2_unicode']['html']],11,'en',['url'=>$fixture['url']]);$b04=$emptyH2['detail']['metadata_factor_observations']['B04'];metadataCheck($b04['recommendation']['trigger']['field']==='empty_secondary_headings'&&$b04['recommendation']['trigger']['count']===1,'empty H2 has evidence-based remediation');
foreach([''," \t\n", "\u{00A0}\u{2003}","<html>\0</html>","<html>\xff</html>"] as $bad){try{Executor::run('metadata',['html'=>$bad],11,'en',['url'=>$fixture['url']]);throw new LogicException('bad HTML accepted');}catch(InvalidArgumentException $e){metadataCheck($e->getMessage()==='INVALID_HTML','invalid HTML rejected');}}
$prefix='<html><head><title>Atlas</title></head><body>'; $suffix='</body></html>';$max=$prefix.'<!--'.str_repeat('x',1048576-strlen($prefix.$suffix)-7).'-->'.$suffix;metadataCheck(strlen($max)===1048576,'exact oneMiB fixture');HtmlEvidenceInput::validate($max,$fixture['url']);metadataCheck(true,'core permits exact HTML budget');
try{HtmlEvidenceInput::validate($max.'x',$fixture['url']);throw new LogicException('over limit accepted');}catch(InvalidArgumentException $e){metadataCheck($e->getMessage()==='INVALID_HTML','over oneMiB rejected');}
try{Executor::run('metadata',['html'=>$max],11,'en',['url'=>$fixture['url']]);throw new LogicException('JSON envelope limit ignored');}catch(InvalidArgumentException $e){metadataCheck($e->getMessage()==='INPUT_TOO_LARGE','service JSON envelope has its own byte budget');}
if($out!=='')file_put_contents(dirname(__DIR__).'/'.$out.'/metadata-matrix.json',json_encode(['checks'=>$checks,'cases'=>$ledger,'factor_ids'=>['B01','B02','B03','B04'],'fully_accepted'=>0,'scope'=>'Independent parsed-HTML metadata contracts; not full semantic/source/service certification'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
echo "PASS $checks metadata assertions across".count($ledger)." independent cases\n";
