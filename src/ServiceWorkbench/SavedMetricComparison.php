<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Store.php';require_once __DIR__.'/ReportComparison.php';require_once __DIR__.'/DatasetComparisonText.php';require_once __DIR__.'/MetricText.php';
require_once __DIR__.'/SavedDatasetScope.php';
/** Read-only scalar history mode. Does not bypass GSC/GA4 row-integrity comparisons. */
final class SavedMetricComparison {
 public const VERSION='saved-metric-comparison-20261110';
 public const PAGE_SERVICES=['page_seo','technical_seo','metadata','content','geo_readiness','schema','images','internal_links','indexability','robots_sitemap','broken_links'];
 public const SERVICES=[...self::PAGE_SERVICES,...SavedDatasetScope::SERVICES,'post_fix_impact','growth_opportunities','decline_detection'];public const PAGE_SIZE=25;
 public static function get(\PDO $db,int $t,int $u,int $p,int $a,int $b,array $filters=[],int $page=1):array{$left=Store::get($db,$t,$u,$p,$a);$right=Store::get($db,$t,$u,$p,$b);return self::compare(self::saved($left),self::saved($right),$filters,$page);}
 private static function saved(array $row):array {
  $r=$row['result'];
  $r['id']=(int)$row['id'];
  if(in_array($r['service'],SavedDatasetScope::PAGE_BOUND,true))$r['url']=$row['page_url']??null;
  return $r;
 }
 public static function compare(array $a,array $b,array $filters=[],int $page=1):array {
  if(!in_array($a['service']??null,self::SERVICES,true)||!in_array($b['service']??null,self::SERVICES,true))throw new \InvalidArgumentException('UNSUPPORTED_COMPARISON_SERVICE');
  foreach([$a,$b] as $report){
   if(in_array($report['service'],self::PAGE_SERVICES,true)){
    $url=$report['url']??null;
    if(!is_string($url)||!in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true)||!parse_url($url,PHP_URL_HOST))
     throw new \InvalidArgumentException('INVALID_REPORT_IDENTITY');
   }
  }
  $metric=$filters['metric']??null;
  if($page<1||$page>100000||array_diff(array_keys($filters),['metric']))throw new \InvalidArgumentException('INVALID_COMPARISON_FILTERS');
  if(array_key_exists('metric',$filters)&&(!is_string($metric)||$metric===''||strlen($metric)>2048||!preg_match('//u',$metric)||preg_match('/[\x00-\x1f\x7f]/',$metric)))throw new \InvalidArgumentException('INVALID_COMPARISON_FILTERS');
  $c=SavedDatasetScope::check($a,$b,ReportComparison::compare($a,$b));$rows=[];
  foreach($c['changes'] as $row)$rows[$row['metric']]=['metric'=>$row['metric'],'change'=>$row,'reason'=>null];
  foreach($c['not_measured'] as $row)$rows[$row['metric']]=['metric'=>$row['metric'],'change'=>null,'reason'=>$row['reason']];
  if(isset($filters['metric']))$rows=isset($rows[$filters['metric']])?[$filters['metric']=>$rows[$filters['metric']]]:[];
  ksort($rows,SORT_STRING);$total=count($rows);$selected=array_slice(array_values($rows),($page-1)*self::PAGE_SIZE,self::PAGE_SIZE);
  foreach($selected as &$row){$row['baseline_period']=self::period($a['metric_provenance'][$row['metric']]['period']??null);$row['current_period']=self::period($b['metric_provenance'][$row['metric']]['period']??null);}unset($row);
  $extra=[];
  if($a['service']==='rank_tracking'&&$c['status']==='COMPARABLE'&&$selected){
   $summary=SavedDatasetScope::rankSummary($a,$b);
   if($summary)$extra['rank_summary']=$summary;
  }
  return $extra+['version'=>self::VERSION,'comparison_kind'=>'SCALAR_METRICS','status'=>$total===0&&isset($filters['metric'])?'INCOMPARABLE':$c['status'],'reason'=>$total===0&&isset($filters['metric'])&&$c['reason']===null?'NO_MATCHING_METRICS':$c['reason'],'filters'=>$filters,'page'=>$page,'page_size'=>self::PAGE_SIZE,'total_groups'=>$total,'total_pages'=>(int)ceil($total/self::PAGE_SIZE),'groups'=>$selected,'baseline'=>self::metadata($a),'current'=>self::metadata($b),'mismatched_fields'=>$c['mismatched_fields'],'comparison_version'=>$c['comparison_version']];
 }
 private static function metadata(array $r):array{return ['id'=>$r['id']??null,'url'=>$r['url']??null,'service'=>$r['service'],'method_version'=>$r['version']??null,'analyzed_at'=>$r['analyzed_at']??null];}
 private static function period(mixed $p,int $depth=0):?array{if(!is_array($p)||$depth>1)return null;$out=[];foreach(['kind','start','end'] as $key)if(is_string($p[$key]??null))$out[$key]=mb_substr($p[$key],0,80);foreach(['baseline','current'] as $key)if(isset($p[$key]))$out[$key]=self::period($p[$key],$depth+1);return $out;}
 private static function periodText(?array $p,array $mt):string{
  if($p===null)return $mt['missing'];
  if(($p['kind']??null)==='COMPARISON_RANGE')return $mt['before'].': '.self::periodText($p['baseline']??null,$mt).' / '.$mt['after'].': '.self::periodText($p['current']??null,$mt);
  return MetricText::period(['period'=>$p],$mt);
 }
 public static function record(array $c,int $project,string $lang):array{
  $t=DatasetComparisonText::get($lang);$mt=MetricText::labels($lang);
  $mt+=match($lang){
   'ru'=>['overlap_contexts'=>'Совпадения по дате, стране и устройству','queries_with_multiple_pages'=>'Запросы с несколькими страницами'],
   'uk','ua'=>['overlap_contexts'=>'Збіги за датою, країною та пристроєм','queries_with_multiple_pages'=>'Запити з кількома сторінками'],
   default=>['overlap_contexts'=>'Overlaps by date, country and device','queries_with_multiple_pages'=>'Queries with multiple pages']
  };
  $flat=['status'=>$t['states'][$c['status']],'status_code'=>$c['status'],'reason'=>$c['reason']===null?null:($c['reason']==='NO_MATCHING_METRICS'?$t['scalar_empty']:ReportComparison::reasonText($c['reason'],$lang)),'changes'=>[],'not_measured'=>[],'limitations'=>[]];
  foreach($c['groups'] as $row){$name=MetricText::name($row['metric'],$mt).' ['.$row['metric'].']';if($row['change']!==null){$change=$row['change'];$change['metric']=$name;$change['unit']=$mt[$change['unit']]??$change['unit'];if(is_string($change['currency']??null)){$change['unit'].=' '.$change['currency'];unset($change['currency']);}$flat['changes'][]=$change;}else $flat['not_measured'][]=['metric'=>$name,'reason'=>ReportComparison::reasonText($row['reason'],$lang)];
   $flat['limitations'][]=$t['period'].' · '.$name.': '.$mt['before'].' '.self::periodText($row['baseline_period'],$mt).' → '.$mt['after'].' '.self::periodText($row['current_period'],$mt);
  }
  $flat['limitations'][]=match($lang){'ru'=>'Изменение измеренных значений не устанавливает причину, статистически значимый тренд или успешное исправление. Равная длительность периодов не учитывает сезонность и пересечение дат.','uk','ua'=>'Зміна виміряних значень не встановлює причину, статистично значущий тренд або успішне виправлення. Однакова тривалість періодів не враховує сезонність і перетин дат.',default=>'A change in measured values does not establish a cause, a statistically significant trend or a successful fix. Equal period duration does not account for seasonality or overlapping dates.'};
  foreach(['baseline','current'] as $side)$flat['limitations'][]=$t[$side].': '.$c[$side]['id'].' · '.$c[$side]['service'].(isset($c[$side]['url'])?' · '.$c[$side]['url']:'').' · '.$t['method'].': '.$c[$side]['method_version'];
  if($c['baseline']['service']===$c['current']['service']){
   if(isset($c['rank_summary']))$flat['limitations'][]=SavedDatasetScope::rankText($c['rank_summary'],$lang);
   $note=SavedDatasetScope::note($c['current']['service'],$lang);
   if($note!==null)$flat['limitations'][]=$note;
  }
  if($c['reason']==='IDENTITY_MISMATCH'&&$c['mismatched_fields']===['version'])$flat['reason']=DatasetComparisonText::mismatch(['version'],$lang);
  elseif($c['mismatched_fields'])$flat['limitations'][]=DatasetComparisonText::mismatch($c['mismatched_fields'],$lang);
  $flat['limitations'][]=$t['scalar_filter'].': '.($c['filters']['metric']??'—');$flat['limitations'][]=$t['page'].': '.$c['page'].' · '.$t['scalar_items'].': '.$c['total_groups'];foreach(['scalar_scope','scalar_page_limit','unverified','no_charge'] as $key)$flat['limitations'][]=$t[$key];
  return ['id'=>$c['current']['id']??0,'created_at'=>gmdate('Y-m-d H:i:s'),'result'=>['service'=>'history','status'=>'PARTIAL','project_id'=>$project,'source'=>'PROJECT_STORED_REPORTS','observed_at'=>$c['current']['analyzed_at'],'url'=>null,'metric_provenance'=>[],'metrics'=>[],'detail'=>['metric_comparison'=>$flat],'checks'=>[],'recommendations'=>[],'limits'=>[$t['scalar_title']]]];
 }
}
