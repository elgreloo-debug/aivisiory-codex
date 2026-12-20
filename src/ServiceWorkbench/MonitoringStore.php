<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/Store.php';
use AIVisiory\Security\Security;
use AIVisiory\LocalAnalysis\LocalReportStore;
/** Manual project alerts remain shared. Scheduled alerts require ownership of the rule and source. */
final class MonitoringStore {
 public static function page(\PDO $db,int $tenant,int $user,int $project,string $kind,int $page=1):array {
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
  $q=$db->prepare('SELECT COUNT(*) FROM '.$table.$where);$q->execute($params);$total=(int)$q->fetchColumn();$pages=max(1,(int)ceil($total/20));$page=min($page,$pages);
  $columns=$kind==='rules'?'id,rule_key,source_service,rules_json,interval_seconds,is_active,next_due_at,
   (SELECT r.id FROM service_runs r WHERE r.id=service_monitor_rules.last_source_run_id
    AND r.tenant_id=service_monitor_rules.tenant_id AND r.project_id=service_monitor_rules.project_id
    AND r.user_id=service_monitor_rules.user_id AND r.service_id=service_monitor_rules.source_service) AS last_source_run_id':'id,run_id,evidence_json,delivery_state,created_at';
  $q=$db->prepare('SELECT '.$columns.' FROM '.$table.$where.' ORDER BY id DESC LIMIT 20 OFFSET '.(($page-1)*20));$q->execute($params);$items=$q->fetchAll(\PDO::FETCH_ASSOC);foreach($items as &$row){$field=$kind==='rules'?'rules':'evidence';$row[$field]=json_decode($row[$field.'_json'],true,32,JSON_THROW_ON_ERROR);unset($row[$field.'_json']);}unset($row);
  return ['items'=>$items,'page'=>$page,'pages'=>$pages,'total'=>$total,'per_page'=>20,'delivery'=>'LOCAL_ONLY_NOT_DELIVERED'];
 }
 public static function toggle(\PDO $db,int $tenant,int $user,int $project,int $id,bool $enabled):array {
  if($id<1||$db->inTransaction())throw new \InvalidArgumentException('INVALID_MONITOR');$db->beginTransaction();
  try{Security::lockProjectAccess($db,$tenant,$user,$project,activeOnly:true);$q=$db->prepare('SELECT id FROM service_monitor_rules WHERE id=? AND tenant_id=? AND project_id=? AND user_id=? FOR UPDATE');$q->execute([$id,$tenant,$project,$user]);if(!$q->fetchColumn())throw new \RuntimeException('LOCAL_REPORT_NOT_FOUND');
   // Retain last_source_run_id: re-enabling does not notify again for unchanged evidence.
   $q=$db->prepare('UPDATE service_monitor_rules SET is_active=?,next_due_at=UTC_TIMESTAMP() WHERE id=? AND tenant_id=? AND project_id=? AND user_id=?');$q->execute([$enabled?1:0,$id,$tenant,$project,$user]);$db->commit();return ['monitor_id'=>$id,'enabled'=>$enabled,'delivery'=>'LOCAL_ONLY_NOT_DELIVERED'];
  }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
 }
}
