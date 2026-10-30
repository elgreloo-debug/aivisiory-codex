<?php
declare(strict_types=1);
namespace AIVisiory\Services;
require_once __DIR__.'/LocalPageAnalyzer.php';
require_once __DIR__.'/../Audit/DiagnosticReport.php';
require_once __DIR__.'/../Recommendations/LocalActionView.php';
/** Versioned bundle of deterministic local observations and prioritized actions. */
final class LocalPageBundle {
 public static function run(array $input):array {
  if(isset($input['diagnostic_version'])){foreach(['http_evidence','crawl_evidence'] as $field)if(array_key_exists($field,$input)&&!is_array($input[$field]))throw new \InvalidArgumentException('INVALID_CAPTURE');$input['decorative_alt_allowed']=true;}
  $report=LocalPageAnalyzer::run('page_seo',$input);
  $rank=['P0'=>0,'P1'=>1,'P2'=>2];
  $actions=$report['recommendations'];
  usort($actions,static function(array $a,array $b)use($rank):int{
   return ($rank[$a['priority']]??99)<=>($rank[$b['priority']]??99)
    ?:strcmp($a['finding_code'],$b['finding_code']);
  });
  $extended=isset($input['diagnostic_version'])?\AIVisiory\Audit\DiagnosticReport::build($input['html'],$report['url'],(int)($input['project_id']??0),(string)($input['lang']??'en'),$input['http_evidence']??[],$input['crawl_evidence']??[]):null;
  $result=['service'=>'page_bundle','analysis_version'=>LocalPageAnalyzer::VERSION,'source'=>'USER_SUPPLIED_HTML','status'=>'LOCAL_ANALYSIS_NOT_LIVE',
   'execution_kind'=>'LOCAL_HTML_PROCESSOR','url'=>$report['url'],
   'metrics'=>$report['metrics'],'findings'=>$report['findings'],
   'recommendations'=>$actions,'summary'=>[
    'findings'=>count($report['findings']),
    'p0'=>count(array_filter($actions,static fn(array $a):bool=>$a['priority']==='P0')),
    'p1'=>count(array_filter($actions,static fn(array $a):bool=>$a['priority']==='P1')),
    'p2'=>count(array_filter($actions,static fn(array $a):bool=>$a['priority']==='P2')),
   ],'limits'=>$report['limits'],'billing_status'=>'NOT_BILLABLE'];
  $result=$extended!==null?self::withDiagnostics($result,$extended):$result;
  $result['action_view']=\AIVisiory\Recommendations\LocalActionView::build($result['recommendations']);
  return $result;
 }
 public static function withDiagnostics(array $result,array $extended):array {
  {
   $result['recommendations']=$extended['recommendations'];
   $result['findings']=array_values(array_map(static fn(array $c):array=>['code'=>$c['code'],'severity'=>$c['severity']],array_filter($extended['checks'],static fn(array $c):bool=>$c['status']==='ISSUE')));
   $result['summary']=['findings'=>count($result['findings'])];foreach(['P0','P1','P2'] as $priority)$result['summary'][strtolower($priority)]=count(array_filter($result['recommendations'],static fn(array $a):bool=>$a['priority']===$priority));
   unset($extended['recommendations']);$result['diagnostics']=$extended;
   $result['metric_provenance']=[];
   foreach($result['metrics'] as $key=>$value){$unit=is_bool($value)?'boolean':(is_int($value)?'count':'text');$result['metric_provenance'][$key]=['value'=>$value,'unit'=>$unit,'source'=>'USER_SUPPLIED_HTML','period'=>['start'=>$extended['captured_at'],'end'=>$extended['captured_at'],'kind'=>'SNAPSHOT'],'reliability'=>'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED','analysis_version'=>$extended['version']];}

  }
  return $result;
 }
}
