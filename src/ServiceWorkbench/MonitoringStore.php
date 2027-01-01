<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Store.php';
require_once __DIR__.'/MonitoringView.php';
require_once __DIR__.'/../Ui/Grid.php';
use AIVisiory\Ui\Grid;
use AIVisiory\Security\Security;
use AIVisiory\LocalAnalysis\LocalReportStore;
/** Manual project alerts remain shared. Scheduled alerts require ownership of the rule and source. */
final class MonitoringStore {
 public static function page(\PDO $db,int $tenant,int $user,int $project,string $kind,int $page=1,array $query=[]):array {
  LocalReportStore::project($db,$tenant,$user,$project);if(!in_array($kind,['rules','alerts'],true)||$page<1||$page>100000)throw new \InvalidArgumentException('INVALID_MONITOR_FILTER');
  $table=$kind==='rules'?'service_monitor_rules':'service_alerts';$where=' WHERE tenant_id=? AND project_id=?';$params=[$tenant,$project];if($kind==='rules'){$where.=' AND user_id=?';$params[]=$user;}
  if($kind==='alerts'){
   $where.=" AND (JSON_CONTAINS_PATH(evidence_json,'one','$.monitor_id')=0 OR EXISTS (
      SELECT 1 FROM service_monitor_rules m
      JOIN service_runs r ON r.tenant_id=m.tenant_id AND r.project_id=m.project_id AND r.user_id=m.user_id
      WHERE m.tenant_id=service_alerts.tenant_id AND m.project_id=service_alerts.project_id
        AND m.user_id=? AND m.id=JSON_EXTRACT(service_alerts.evidence_json,'$.monitor_id')
        AND r.id=service_alerts.run_id AND r.id=JSON_EXTRACT(service_alerts.evidence_json,'$.source_run_id')
   ))";
   $params[]=$user;
  }
  $lang=\AIVisiory\LocalAnalysis\WorkspaceText::locale($query['lang']??'en');
  $t=MonitoringView::text($lang);
  $grid=Grid::live(['mon_q'=>$query['q']??'','mon_sort'=>$query['sort']??'id','mon_dir'=>$query['dir']??'desc'],
      $lang,20,MonitoringView::sorts($kind),'mon');
  $snapshot=null;
  if(isset($query['snapshot'])){
   $snapshot=filter_var($query['snapshot'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if(!$snapshot)throw new \InvalidArgumentException('INVALID_MONITOR_SNAPSHOT');
   $where.=' AND id<=?';
   $params[]=$snapshot;
  }
  // Rule identifiers are ASCII, JSON strings are binary. Compare display labels as UTF-8.
  $localized=static fn(string $field,array $labels)=>Grid::eventLabels($db,
      "(CONVERT(($field) USING utf8mb4) COLLATE utf8mb4_unicode_ci)",$labels);
  $op=['lt'=>'<','gt'=>'>'];
  if($kind==='rules'){
   // Only the owner's source may participate, including in the filter and ordering.
   $report='(SELECT r.id FROM service_runs r WHERE r.id=service_monitor_rules.last_source_run_id
    AND r.tenant_id=service_monitor_rules.tenant_id AND r.project_id=service_monitor_rules.project_id
    AND r.user_id=service_monitor_rules.user_id AND r.service_id=service_monitor_rules.source_service)';
   $columns='id,rule_key,source_service,rules_json,interval_seconds,is_active,next_due_at,'.$report.' AS last_source_run_id';
   $sources=$t['sources'];
   foreach(Catalog::all() as $code=>$service)$sources[$code]??=Catalog::title($code,$lang,[$code=>$service]);
   $fields=['id'=>'id','name'=>'rule_key','source'=>$localized('source_service',$sources),
    'state'=>"IF(is_active=1,".$db->quote($t['active']).",".$db->quote($t['paused']).")",
    'metric'=>$localized("rules_json->>'$[0].metric'",$t['metrics']),
    'operator'=>$localized("rules_json->>'$[0].operator'",$op),
    'threshold'=>"CAST(rules_json->>'$[0].threshold' AS DOUBLE)",'interval'=>'interval_seconds',
    'due'=>'IF(is_active=1,next_due_at,NULL)','report'=>$report];
   // A schedule may contain several conditions. Search all, order by the labelled first one.
   $search=array_values(array_diff_key($fields,array_flip(['metric','operator','threshold'])));
   $search[]='source_service';
   if($grid->search!==''){
    $conditions=$grid->filter(['c.rule_id','c.metric',$localized('c.metric',$t['metrics']),
        $localized('c.operation',$op),'c.boundary'],$params);
    $where.=" AND (EXISTS (SELECT 1 FROM JSON_TABLE(rules_json,'$[*]' COLUMNS (
      rule_id VARCHAR(64) PATH '$.id',metric VARCHAR(64) PATH '$.metric',
      operation VARCHAR(3) PATH '$.operator',boundary DOUBLE PATH '$.threshold'
    )) c WHERE 1=1".$conditions.") OR (1=1".$grid->filter($search,$params)."))";
   }
  }else{
   $own='EXISTS(SELECT 1 FROM service_runs s WHERE s.tenant_id=service_alerts.tenant_id
    AND s.project_id=service_alerts.project_id AND s.id=service_alerts.run_id AND s.user_id=?)';
   // The form stores the same internal condition ID for different schedules.
   // Resolve the actual label only inside the ownership boundary above.
   $rule="COALESCE((SELECT CONVERT(m.rule_key USING utf8mb4) COLLATE utf8mb4_unicode_ci FROM service_monitor_rules m
      WHERE m.tenant_id=service_alerts.tenant_id AND m.project_id=service_alerts.project_id
      AND m.id=JSON_EXTRACT(service_alerts.evidence_json,'$.monitor_id')),
      evidence_json->>'$.rule_id')";
   $columns='id,run_id,evidence_json,delivery_state,created_at,'.$own.' AS can_open,'.$rule.' AS rule_name';
   $fields=['id'=>'id','date'=>'created_at','observed'=>"evidence_json->>'$.observed_at'",
     'rule'=>$rule,'metric'=>$localized("evidence_json->>'$.metric'",$t['metrics']),
     'operator'=>$localized("evidence_json->>'$.operator'",$op),
     'value'=>"CAST(evidence_json->>'$.value' AS DOUBLE)",'threshold'=>"CAST(evidence_json->>'$.threshold' AS DOUBLE)",
     'report'=>'run_id'];
   $where.=$grid->filter([...array_values($fields),"evidence_json->>'$.metric'",
      "REPLACE(REPLACE(evidence_json->>'$.observed_at','T',' '),'Z',' UTC')"],$params);
  }
  $q=$db->prepare('SELECT COUNT(*),MAX(id) FROM '.$table.$where);
  $q->execute($params);
  [$count,$max]=$q->fetch(\PDO::FETCH_NUM);
  $total=(int)$count;
  $pages=max(1,(int)ceil($total/20));
  $page=min($page,$pages);
  if($snapshot===null&&$total){
   $snapshot=(int)$max;
   $where.=' AND id<=?';
   $params[]=$snapshot;
  }
  $q=$db->prepare('SELECT '.$columns.' FROM '.$table.$where.' ORDER BY '.$grid->order($fields,'id DESC').' LIMIT 20 OFFSET '.(($page-1)*20));
  $q->execute($kind==='alerts'?[$user,...$params]:$params);
  $items=$q->fetchAll(\PDO::FETCH_ASSOC);
  foreach($items as &$row){
   $field=$kind==='rules'?'rules':'evidence';
   $row[$field]=json_decode($row[$field.'_json'],true,32,JSON_THROW_ON_ERROR);
   unset($row[$field.'_json']);
   if($kind==='rules')$row['source_label']=$sources[$row['source_service']]??$row['source_service'];
   else $row['can_open']=(bool)$row['can_open'];
  }
  unset($row);
  return ['items'=>$items,'page'=>$page,'pages'=>$pages,'total'=>$total,'per_page'=>20,
    'snapshot'=>$snapshot,'delivery'=>'LOCAL_ONLY_NOT_DELIVERED'];
 }
 public static function toggle(\PDO $db,int $tenant,int $user,int $project,int $id,bool $enabled):array {
  if($id<1||$db->inTransaction())throw new \InvalidArgumentException('INVALID_MONITOR');$db->beginTransaction();
  try{Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);$q=$db->prepare('SELECT id FROM service_monitor_rules WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? FOR UPDATE');$q->execute([$id,$tenant,$project,$user]);if(!$q->fetchColumn())throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
   // Retain last_source_run_id: re-enabling does not notify again for unchanged evidence.
   $q=$db->prepare('UPDATE service_monitor_rules SET is_active=?,next_due_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND project_id=? AND user_id=?');$q->execute([$enabled?1:0,$id,$tenant,$project,$user]);$db->commit();return ['monitor_id'=>$id,'enabled'=>$enabled,'delivery'=>'LOCAL_ONLY_NOT_DELIVERED'];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
