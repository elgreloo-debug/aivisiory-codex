<?php
declare(strict_types=1);
namespace AIVisiory\PageSet;
require_once __DIR__.'/../ServiceWorkbench/Pdf.php';
require_once __DIR__.'/PageSetText.php';

/** Reuse the existing PHP PDF renderer to export the authorized page-set evidence. */
final class PageSetPdf {
 public static function render(array $saved,string $lang='en'):string {
  $report=$saved['result']??null;$id=filter_var($saved['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if(!$id||!is_array($report)||($report['source']??null)!=='USER_SUPPLIED_PAGE_SET'||!is_array($report['internal_link_graph']??null))throw new \InvalidArgumentException('INVALID_PAGE_SET_REPORT');
  $labels=PageSetText::graphLabels($lang);$observed=$report['captured_at']??null;
  $checks=[['code'=>$labels['graph'],'status'=>'SAMPLE_ONLY','severity'=>'—','source'=>'USER_SUPPLIED_PAGE_SET','observed_at'=>$observed,'evidence'=>$report['internal_link_graph']]];
  if(is_array($report['comparison']['internal_link_graph']??null))$checks[]=['code'=>$labels['graph_comparison'],'status'=>$report['comparison']['internal_link_graph']['status']??'NOT_MEASURED','severity'=>'—','source'=>'USER_SUPPLIED_PAGE_SET','observed_at'=>$observed,'evidence'=>$report['comparison']['internal_link_graph']];
  $adapted=['id'=>$id,'created_at'=>(string)($saved['created_at']??''),'result'=>[
   'service'=>'reports','source'=>'USER_SUPPLIED_PAGE_SET','status'=>'PARTIAL','observed_at'=>$observed,'url'=>null,
   'metric_provenance'=>$report['metric_provenance']??[],'checks'=>$checks,
   'recommendations'=>$report['recommendations']??[],'limits'=>$report['limits']??[],
   'detail'=>[]
  ]];
  return \AIVisiory\ServiceWorkbench\Pdf::render($adapted,$lang);
 }
}
