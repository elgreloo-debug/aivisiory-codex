<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/../src/ServiceWorkbench/Csv.php';
require_once __DIR__.'/../src/ServiceWorkbench/FormSchemas.php';
require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\{Executor,View,Pdf,Csv,FormSchemas};
use AIVisiory\Seo\{SiteGraphEvidence,FactorPresentation};
$f=json_decode(file_get_contents(__DIR__.'/fixtures/site_graph_20261105/graph.json'),true,512,JSON_THROW_ON_ERROR);$n=0;
function sc(bool $ok,string $message):void{global $n;$n++;if(!$ok)throw new RuntimeException($message);}
$out=getenv('AIVISIORY_GRAPH_OUT')?:null;
if($out!==null){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..'))throw new RuntimeException('INVALID_OUTPUT');if(is_file($out.'/receipt.json'))throw new RuntimeException('SEALED_OUTPUT');if(!is_dir($out.'/pdf'))mkdir($out.'/pdf',0775,true);}
foreach(['en','ru','uk','ua'] as $lang){
 $r=Executor::run('technical_seo',['site_graph'=>$f['input']],71,$lang);sc($r['metrics']===$f['expected_metrics'],'graph dispatch');sc($r['version']==='technical-seo-20261106-inventory'&&$r['detail']['method']===SiteGraphEvidence::VERSION,'method version');sc($r['source']==='USER_IMPORTED','honest source');sc(count($r['checks'])===7,'seven factors');
 $saved=['id'=>505,'created_at'=>'2026-11-05 12:00:00','result'=>$r];$before=json_encode($saved);$html=View::render($saved,$lang);$pdf=Pdf::render($saved,$lang);$csv=Csv::render($r);
 foreach($r['checks'] as $check){$id=$check['code'];$display=FactorPresentation::check($check,$lang);sc(str_contains($html,htmlspecialchars($display['limitation'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')),$id.' localized scope');sc(str_contains($csv,'site_graph_factor_observations.'.$id.'.evidence'),$id.' CSV evidence');sc($display['recommendation']!=='',$id.' recommendation');}
 sc(str_contains($pdf,'/ToUnicode')&&str_contains($pdf,'/StructTreeRoot'),'tagged Unicode PDF');sc(json_encode($saved)===$before,'exports immutable');sc(Executor::run('technical_seo',['site_graph'=>$f['input']],71,$lang)['detail']['site_graph_factor_observations']===$r['detail']['site_graph_factor_observations'],'repeat deterministic');
 if($out!==null)file_put_contents($out.'/pdf/graph-'.$lang.'.pdf',$pdf);
}
$branches=FormSchemas::all()['technical_seo']['branches'];sc(isset($branches[count($branches)-1]['properties']['site_graph']),'real UI input branch');
foreach([['technical_seo',['html'=>'x','site_graph'=>$f['input']]],['content',['site_graph'=>$f['input']]]] as [$service,$data]){try{Executor::run($service,$data,71);throw new LogicException('ambiguous graph accepted');}catch(InvalidArgumentException $e){sc($e->getMessage()==='GRAPH_BRANCH_CONFLICT','no silently discarded input');}}
$result=['status'=>'PASS','assertions'=>$n,'pdfs'=>4,'fully_accepted'=>false];if($out!==null)file_put_contents($out.'/chain.json',json_encode($result,JSON_PRETTY_PRINT)."\n");echo json_encode($result)."\n";
