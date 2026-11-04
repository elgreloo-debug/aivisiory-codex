<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/ReportComparison.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
use AIVisiory\ServiceWorkbench\{ReportComparison as C,View,Pdf};
$expected=json_decode(file_get_contents(__DIR__.'/fixtures/comparison_top_level_reasons.json'),true,512,JSON_THROW_ON_ERROR);
$base=['service'=>'gsc','scope'=>'SUPPLIED_DATASET','source'=>'USER_IMPORTED','version'=>'test','url'=>null,'project_id'=>7,'metrics'=>[],'metric_provenance'=>[]];
$missingProject=$base;unset($missingProject['project_id']);$otherProject=$base;$otherProject['project_id']=8;$missingProvenance=$base;unset($missingProvenance['metric_provenance']);
$cases=['MISSING_PROJECT_SCOPE'=>[$missingProject,$base],'IDENTITY_MISMATCH'=>[$base,$otherProject],'MISSING_METRIC_PROVENANCE'=>[$base,$missingProvenance],'NO_COMPARABLE_METRICS'=>[$base,$base]];
$count=0;
function reasonOk(bool $ok,string $name):void{global $count;if(!$ok)throw new RuntimeException($name);$count++;}
function pdfWords(string $pdf):string{preg_match_all('/<([0-9A-F]+)> Tj/',$pdf,$matches);return implode(' ',array_map(static fn($hex)=>mb_convert_encoding(hex2bin($hex),'UTF-8','UTF-16BE'),$matches[1]));}
foreach($cases as $code=>[$before,$after]){
 $comparison=C::compare($before,$after);reasonOk($comparison['reason']===$code&&$comparison['status']==='INCOMPARABLE','actual branch '.$code);
 foreach(['en','ru','uk','ua'] as $lang){
  $message=$expected[$lang==='ua'?'uk':$lang][$code];
  $saved=['id'=>1,'created_at'=>'2026-11-03 00:00:00','result'=>['service'=>'gsc','status'=>'PARTIAL','source'=>'USER_IMPORTED','observed_at'=>null,'url'=>null,'metric_provenance'=>[],'detail'=>['metric_comparison'=>$comparison],'checks'=>[],'recommendations'=>[],'limits'=>[]]];
  $original=serialize($saved);$html=View::render($saved,$lang);$pdf=Pdf::render($saved,$lang);
  reasonOk(str_contains($html,$message),'HTML '.$lang.' '.$code);
  reasonOk(str_contains(pdfWords($pdf),$message),'PDF final text '.$lang.' '.$code);
  reasonOk(serialize($saved)===$original,'immutable source '.$lang.' '.$code);
 }
}
$unknown='<script>alert(1)</script>';$saved['result']['detail']['metric_comparison']['reason']=$unknown;
reasonOk(str_contains(View::render($saved,'ru'),'&lt;script&gt;alert(1)&lt;/script&gt;'),'unknown code HTML escaping');
reasonOk(C::reasonText('NEW_REASON','ru')==='NEW_REASON','unknown reason retained');
echo "PASS $count top-level comparison branch/HTML/PDF/immutability checks\n";
