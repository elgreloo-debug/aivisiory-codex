<?php
declare(strict_types=1);
namespace AIVisiory\Services;
/** Local, escaped HTML preview of a supplied persisted report. Not a PDF export. */
final class LocalReportRenderer {
 public static function render(string $reportId,array $record):array {
  if(!preg_match('/^[a-zA-Z0-9_-]{1,100}$/D',$reportId))throw new \InvalidArgumentException('INVALID_REPORT_ID');
  if(($record['report_id']??null)!==$reportId)throw new \DomainException('REPORT_ID_MISMATCH');
  $title=$record['title']??null;$sections=$record['sections']??null;
  if(!is_string($title)||trim($title)===''||strlen($title)>240||!is_array($sections)||!array_is_list($sections)||!$sections||count($sections)>50)throw new \InvalidArgumentException('INVALID_REPORT_RECORD');
  $esc=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
  $html='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$esc($title).'</title><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"></head><body><main><h1>'.$esc($title).'</h1>';
  $count=0;
  foreach($sections as $section){
   if(!is_array($section)||!is_string($section['heading']??null)||!is_string($section['body']??null)||trim($section['heading'])===''||strlen($section['heading'])>240||strlen($section['body'])>20000)throw new \InvalidArgumentException('INVALID_REPORT_SECTION');
   $html.='<section><h2>'.$esc($section['heading']).'</h2><p>'.nl2br($esc($section['body']),false).'</p></section>';$count++;
  }
  $html.='</main></body></html>';
  return ['service'=>'reports','source'=>'USER_SUPPLIED_DATA','status'=>'LOCAL_PREVIEW_NOT_PDF','observed_at'=>null,'execution_kind'=>'LOCAL_HTML_RENDER','billable'=>false,'limits'=>['Input report must be supplied explicitly; no database read, PDF generation, live provider verification or billing.'],'result'=>['report_id'=>$reportId,'section_count'=>$count,'html'=>$html,'pdf_ready'=>false]];
 }
}
