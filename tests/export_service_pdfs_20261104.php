<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{Executor,Pdf};
$out=getenv('AIVISIORY_SERVICE_PDFS_OUT')?:'';if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..'))throw new RuntimeException('OUTPUT_REQUIRED');$folder=dirname(__DIR__).'/'.$out;if(is_dir($folder)&&glob($folder.'/*.pdf'))throw new RuntimeException('REFUSE_EXISTING_PDF_SUITE');if(!is_dir($folder))mkdir($folder,0775,true);
$f=json_decode(file_get_contents(__DIR__.'/fixtures/service_inputs_v276.json'),true,512,JSON_THROW_ON_ERROR);$rows=[];
foreach(['en','ru','uk'] as $lang){$base=Executor::run('page_seo',$f['inputs']['page_seo'],7,$lang,['url'=>$f['url']]);$context=['url'=>$f['url'],'report'=>['id'=>1,'created_at'=>'2026-11-04 00:00:00','result'=>$base],'records'=>[]];foreach($f['inputs'] as $id=>$input){$r=Executor::run($id,$input,7,$lang,$context);$pdf=Pdf::render(['id'=>622,'created_at'=>'2026-11-04 12:00:00','result'=>$r],$lang);file_put_contents($folder.'/'.$id.'-'.$lang.'.pdf',$pdf);$rows[]=['service'=>$id,'locale'=>$lang,'sha256'=>hash('sha256',$pdf)];}}
file_put_contents($folder.'/exports.json',json_encode(['scope'=>'Representative supplied fixtures for35 services plus4 features,not complete service acceptance','files'=>$rows],JSON_PRETTY_PRINT));echo 'PASS exported '.count($rows)." representative service PDFs\n";
