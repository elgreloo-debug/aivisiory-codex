<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/LocalReportRenderer.php';
/** Deterministic CSV export of caller-provided reports; no filesystem, database or network access. */
final class LocalReportCsvExporter {
 public static function export(string $reportId,array $record):array {
  // Reuse the HTML renderer's strict ID, section and size validation.
  $preview=LocalReportRenderer::render($reportId,$record);
  $rows=[['report_id','title','section_number','heading','body']];
  foreach($record['sections'] as $index=>$section){
   $rows[]=[$reportId,$record['title'],(string)($index+1),$section['heading'],$section['body']];
  }
  $stream=fopen('php://temp/maxmemory:1048576','w+');
  if($stream===false)throw new \RuntimeException('CSV_STREAM_UNAVAILABLE');
  try {
   foreach($rows as $row){
    $safe=array_map(static function(string $value):string {
     // Spreadsheet applications may evaluate formulas, including after leading whitespace.
     if(preg_match('/^[\s\x00-\x1F]*[=+@\-]/u',$value)===1){return "'".$value;}
     return $value;
    },$row);
    if(fputcsv($stream,$safe,',','"','')===false)throw new \RuntimeException('CSV_WRITE_FAILED');
   }
   rewind($stream);$csv=stream_get_contents($stream);
   if(!is_string($csv))throw new \RuntimeException('CSV_READ_FAILED');
  } finally {fclose($stream);}
  return ['service'=>'reports','source'=>'USER_SUPPLIED_DATA','status'=>'LOCAL_CSV_EXPORT','execution_kind'=>'LOCAL_CSV_RENDER','observed_at'=>null,'billable'=>false,'limits'=>['CSV generated from explicitly supplied records; no database persistence, PDF or provider verification.'],'result'=>['report_id'=>$reportId,'section_count'=>$preview['result']['section_count'],'mime_type'=>'text/csv; charset=UTF-8','filename'=>$reportId.'.csv','csv'=>$csv]];
 }
}
