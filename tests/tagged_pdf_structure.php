<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\Pdf;
$saved=['id'=>7,'created_at'=>'2026-11-03 00:00:00','result'=>['service'=>'gsc','status'=>'PARTIAL','source'=>'USER_IMPORTED','url'=>null,'metric_provenance'=>[],'detail'=>[],'checks'=>[],'recommendations'=>[],'limits'=>[str_repeat('Paragraph sequence continues across pages. ',600)]]];
$original=serialize($saved);$n=0;
foreach(['en','ru','uk','ua'] as $lang){$pdf=Pdf::render($saved,$lang);foreach(['/StructTreeRoot','/StructParents','/ParentTree','/MCID','/S /Document','/S /H1','/MarkInfo << /Marked true >>','/Artifact BMC','/Info '] as $needle){if(!str_contains($pdf,$needle))throw new RuntimeException('missing structure '.$needle);$n++;}if(serialize($saved)!==$original)throw new RuntimeException('mutated report');$n++;
 $out=getenv('AIVISIORY_PDF_SAMPLE_OUT')?:'';if($out!==''){if(!preg_match('~^verification/[a-zA-Z0-9_/-]+$~D',$out)||str_contains($out,'..'))throw new RuntimeException('INVALID_OUTPUT');$dir=dirname(__DIR__).'/'.$out;if(!is_dir($dir))mkdir($dir,0775,true);file_put_contents($dir.'/wrapped-'.$lang.'.pdf',$pdf);}
}
echo "PASS $n tagged PDF structural smoke checks\n";
