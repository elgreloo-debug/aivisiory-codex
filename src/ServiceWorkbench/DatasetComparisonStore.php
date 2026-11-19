<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Store.php';
require_once __DIR__.'/DatasetComparison.php';
require_once __DIR__.'/DatasetComparisonText.php';
require_once __DIR__.'/MetricText.php';
/** Both report IDs pass the existing project, tenant, user and membership checks. Never writes. */
final class DatasetComparisonStore {
 public static function get(\PDO $db,int $tenant,int $user,int $project,int $baseline,int $current,array $dimensions,array $filters=[],int $page=1):array {
  $left=Store::get($db,$tenant,$user,$project,$baseline);$right=Store::get($db,$tenant,$user,$project,$current);
  $a=$left['result'];$b=$right['result'];$a['id']=$baseline;$b['id']=$current;
  return DatasetComparison::compare($a,$b,$dimensions,$filters,$page);
 }
 /** Project into the existing immutable comparison renderer, including its tagged PDF path. */
 public static function record(array $comparison,int $project,string $lang):array {
  $text=DatasetComparisonText::get($lang);$metricText=MetricText::labels($lang);$flat=['status'=>$text['states'][$comparison['status']],'status_code'=>$comparison['status'],'reason'=>$comparison['reason']===null?null:DatasetComparisonText::reason($comparison['reason'],$lang),'changes'=>[],'not_measured'=>[],'limitations'=>[]];
  $aggregate=$comparison['aggregate_comparison'];
  if($aggregate['reason']!==null)$flat['limitations'][]=ReportComparison::reasonText($aggregate['reason'],$lang);
  if(!empty($aggregate['mismatched_fields']))$flat['limitations'][]=implode(', ',$aggregate['mismatched_fields']);
  foreach($aggregate['not_measured'] as $missing){$reason=$missing['reason'];if($comparison['reason']!=='REPORT_CONTEXT_NOT_COMPARABLE'&&$reason==='SOURCE_UNIT_OR_MEASUREMENT_MISMATCH')$reason='NOT_MEASURED';$flat['limitations'][]=($metricText[$missing['metric']]??$missing['metric']).': '.ReportComparison::reasonText($reason,$lang);}
  foreach(['timezone','property','filters','currency'] as $key){$left=$key==='currency'?$comparison['baseline']['currency']:($comparison['baseline']['source_context'][$key]??null);$right=$key==='currency'?$comparison['current']['currency']:($comparison['current']['source_context'][$key]??null);if($left!==$right)$flat['limitations'][]=$text['context_labels'][$key].': '.json_encode($left,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).' → '.json_encode($right,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}

  foreach($comparison['groups'] as $group){
   $label=json_encode($group['dimensions'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
   if($group['reason']!==null)$flat['not_measured'][]=['metric'=>$label,'reason'=>ReportComparison::reasonText($group['reason'],$lang)];
   foreach($group['changes'] as $change){$change['metric']=$label.' :: '.($metricText[$change['metric']]??$change['metric']);$change['unit']=$metricText[$change['unit']]??$change['unit'];if(is_string($change['currency']??null)){$change['unit'].=' '.$change['currency'];unset($change['currency']);}$flat['changes'][]=$change;}
   foreach($group['not_measured'] as $missing)$flat['not_measured'][]=['metric'=>$label.' :: '.($metricText[$missing['metric']]??$missing['metric']),'reason'=>ReportComparison::reasonText($missing['reason'],$lang)];
  }
  foreach(['baseline','current'] as $side){$m=$comparison[$side];$flat['limitations'][]=$text[$side].': '.($m['id']??'—').' · '.$text['method'].': '.($m['method_version']??'—');$flat['limitations'][]=$text['period'].': '.json_encode($m['period'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);$flat['limitations'][]=$text['context'].': '.json_encode($m['source_context'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
  $flat['limitations'][]=$text['filters'].': '.json_encode($comparison['filters'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  $flat['limitations'][]=$text['page'].': '.$comparison['page'].($comparison['total_pages']>0?' / '.$comparison['total_pages']:'').' · '.$text['groups'].': '.$comparison['total_groups'];
  foreach(['unverified','scope_limit','page_limit','no_charge'] as $key)$flat['limitations'][]=$text[$key];
  return ['id'=>$comparison['current']['id']??0,'created_at'=>gmdate('Y-m-d H:i:s'),'result'=>['service'=>'history','status'=>'PARTIAL','project_id'=>$project,'source'=>'PROJECT_STORED_REPORTS','observed_at'=>$comparison['current']['analyzed_at'],'url'=>null,'metric_provenance'=>[],'metrics'=>[],'detail'=>['metric_comparison'=>$flat],'checks'=>[],'recommendations'=>[],'limits'=>[$text['title']]]];
 }
}
