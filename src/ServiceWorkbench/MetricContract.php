<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Input.php';require_once __DIR__.'/NativeImport.php';
/** Scalar leaf provenance; historical result payloads remain readable. */
final class MetricContract {
 public static function build(array $metrics,array $detail,array $input,string $source,string $analyzedAt):array {
  $period=$detail['period']??null;
  if($period===null&&isset($detail['observations'])){
   $times=array_values(array_filter(array_column($detail['observations'],'observed_at'),'is_string'));
   if($times){sort($times,SORT_STRING);$period=['start'=>$times[0],'end'=>$times[array_key_last($times)],'kind'=>'SUPPLIED_OBSERVATION_RANGE'];}
  }
  $period??=['start'=>$detail['observed_at']??$analyzedAt,'end'=>$detail['observed_at']??$analyzedAt,'kind'=>isset($detail['observed_at'])?'SUPPLIED_OBSERVATION_SNAPSHOT':'ANALYSIS_SNAPSHOT_NOT_SOURCE_PERIOD'];
  $scope=[];if(isset($detail['entity'])&&is_string($detail['entity']))$scope['entity']=[mb_strtolower($detail['entity'],'UTF-8')];if(isset($input['_source_context']))$scope['source_context']=NativeImport::context($input['_source_context']);
  foreach(['url','country','device','channel','search_type','metric_definition'] as $dimension){
   $values=[];if(isset($input[$dimension])&&is_scalar($input[$dimension]))$values[]=(string)$input[$dimension];
   foreach($input['rows']??[] as $row)if(is_array($row)&&isset($row[$dimension])&&is_scalar($row[$dimension]))$values[]=(string)$row[$dimension];
   if($values){$values=array_values(array_unique($values));sort($values,SORT_STRING);$scope[$dimension]=$values;}
  }
  if(isset($input['url_inventory'],$detail['inventory']))$scope['url_inventory']=array_intersect_key($detail['inventory'],array_flip(['root','input_sha256','inventory_declared_complete']));
  if(isset($input['site_graph'],$detail['inventory']))$scope['site_graph']=array_intersect_key($detail['inventory'],array_flip(['root','inventory_sha256','inventory_declared_complete','closed_inventory']));
  $out=[];if(isset($input['baseline_period'],$input['current_period'])){$b=Input::period($input['baseline_period']);$a=Input::period($input['current_period']);if($b['end']>=$a['start'])throw new \InvalidArgumentException('OVERLAPPING_COMPARISON_PERIODS');}
  $walk=function(array $items,string $prefix='')use(&$walk,&$out,$detail,$input,$source,$period,$analyzedAt,$scope):void{
   foreach($items as $key=>$value){$name=$prefix===''?(string)$key:$prefix.'.'.$key;if(is_array($value)){$walk($value,$name);continue;}
    if(!is_int($value)&&!is_float($value)&&!is_bool($value)&&$value!==null)throw new \LogicException('NON_NUMERIC_METRIC');
    $parts=explode('.',$name);$leaf=end($parts);$unit=match(true){$leaf==='percent_change'||str_ends_with($leaf,'_percent')=>'percent',str_ends_with($leaf,'_ms')=>'milliseconds',$leaf==='cls'||str_ends_with($leaf,'_rate')||in_array($leaf,['ctr','lighthouse_performance'],true)=>'ratio',str_contains($name,'revenue_cents')=>'minor_currency_units',str_contains($name,'width')=>'CSS_pixels',is_bool($value)=>'boolean',$leaf==='position'=>'average_position',default=>'count'};
    $p=$period;if($leaf==='before'&&isset($input['baseline_period']))$p=Input::period($input['baseline_period']);elseif($leaf==='after'&&isset($input['current_period']))$p=Input::period($input['current_period']);elseif(in_array($leaf,['absolute_change','percent_change'],true)&&isset($input['baseline_period'],$input['current_period'])){$before=Input::period($input['baseline_period']);$after=Input::period($input['current_period']);$p=['start'=>$before['start'],'end'=>$after['end'],'kind'=>'COMPARISON_RANGE','baseline'=>$before,'current'=>$after];}
    $reliability=$source==='PROJECT_STORED_REPORTS'?'SERVER_RECORD_WITH_ORIGINAL_SOURCE_LIMITS':'USER_SUPPLIED_NOT_INDEPENDENTLY_VERIFIED';
    if($p['kind']==='ANALYSIS_SNAPSHOT_NOT_SOURCE_PERIOD')$reliability='SOURCE_PERIOD_NOT_PROVIDED';
    $out[$name]=['sample_scope'=>$scope,'value'=>$value,'unit'=>$unit,'currency'=>$unit==='minor_currency_units'?($detail['currency']??null):null,'source'=>$source,'period'=>$p,'reliability'=>$value===null?'NOT_MEASURED':$reliability,'analyzed_at'=>$analyzedAt];
   }
  };$walk($metrics);return $out;
 }
}
