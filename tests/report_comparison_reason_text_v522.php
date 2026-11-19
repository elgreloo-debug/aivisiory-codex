<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/ReportComparison.php';
require_once __DIR__.'/../src/ServiceWorkbench/View.php';
require_once __DIR__.'/../src/ServiceWorkbench/Pdf.php';
require_once __DIR__.'/support/PdfUnicodeText.php';

use AIVisiory\ServiceWorkbench\ReportComparison;

$expected=[
 'en'=>'Periods differ or are not comparable.',
 'ru'=>'Периоды различаются или несопоставимы.',
 'ua'=>'Періоди відрізняються або непорівнювані.',
];
foreach($expected as $lang=>$text){
 if(ReportComparison::reasonText('PERIOD_SCOPE_MISMATCH',$lang)!==$text)throw new RuntimeException('LOCALIZED_COMPARISON_REASON_'.$lang);
}
if(ReportComparison::reasonText('UNKNOWN_REASON','ru')!=='UNKNOWN_REASON')throw new RuntimeException('UNKNOWN_REASON_MUST_REMAIN_VISIBLE');
foreach(['ru'=>'Периоды различаются или несопоставимы.','ua'=>'Періоди відрізняються або непорівнювані.'] as $lang=>$text){
 $saved=['id'=>1,'result'=>['service'=>'gsc','status'=>'PARTIAL','source'=>'USER_IMPORTED','observed_at'=>null,'metric_provenance'=>[],'detail'=>['metric_comparison'=>['status'=>'PARTIAL_COMPARISON','changes'=>[],'not_measured'=>[['metric'=>'clicks','reason'=>'PERIOD_SCOPE_MISMATCH']],'limitations'=>[]]],'checks'=>[],'recommendations'=>[],'limits'=>[]]];
 if(!str_contains(\AIVisiory\ServiceWorkbench\View::render($saved,$lang),$text))throw new RuntimeException('VIEW_REASON_NOT_LOCALIZED_'.$lang);
}
$pdfSaved=['id'=>1,'created_at'=>'2026-10-30 00:00:00','result'=>['service'=>'gsc','status'=>'PARTIAL','source'=>'USER_IMPORTED','url'=>null,'metric_provenance'=>[],'detail'=>['metric_comparison'=>['status'=>'PARTIAL_COMPARISON','changes'=>[],'not_measured'=>[['metric'=>'clicks','reason'=>'PERIOD_SCOPE_MISMATCH']],'limitations'=>[]]],'checks'=>[],'recommendations'=>[],'limits'=>[]]];
$pdf=\AIVisiory\ServiceWorkbench\Pdf::render($pdfSaved,'ru');
if(!str_contains(PdfUnicodeText::extract($pdf),'Периоды различаются или несопоставимы.'))throw new RuntimeException('PDF_REASON_NOT_LOCALIZED');
echo "PASS localized comparison reasons\n";
